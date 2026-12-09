<?php

namespace App\Services\Export\Definitions;

use App\Enums\IntakeTicketDisplayStatus;
use App\Enums\Permission;
use App\Models\IntakeTicket;
use App\Models\User;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Intake\IntakeAccess;
use App\Services\Intake\IntakeTicketFilterInput;
use App\Services\Intake\IntakeTicketFilters;
use App\Services\Intake\IntakeTicketPeopleLoader;
use App\Services\Intake\TicketCodeCodec;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;
use App\Support\IntakePeriod;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Generator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\LazyCollection;
use Illuminate\Validation\ValidationException;

/**
 * The tickets of one governorate and month with who made, used and revoked each (#230), under the same filters as the
 * list. It has no number column at all: the numbers of tickets still to hand out are the other export, and a used,
 * revoked or expired ticket's number is never shown. The person's name and national id are written only when the
 * exporter may see persons, as on the screen. The audit entry keeps the filter keys and the row count.
 */
final class IntakeTicketLogExport extends ExcelOnlyDefinition
{
    public const KEY = 'intake_ticket_log';

    private const COLUMN_KEYS = [
        'status', 'governorate', 'period', 'expires_at', 'creator', 'created_at', 'person_name', 'national_id',
        'used_at', 'revoker', 'revoked_at', 'failed_attempts', 'last_failed_at', 'note',
    ];

    private const CHUNK = 500;

    public function __construct(
        private readonly IntakeTicketRepository $tickets,
        private readonly TicketCodeCodec $codec,
        private readonly LookupMapCache $lookups,
        private readonly IntakeTicketFilterInput $input,
        private readonly IntakeTicketPeopleLoader $people,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('intake.log_export.table');
    }

    public function fileStem(): string
    {
        return 'intake-ticket-log';
    }

    public function permissions(): array
    {
        return [Permission::IntakeTicketsManage->value];
    }

    public function rules(): array
    {
        return [
            'governorate_id' => ['required', 'integer', 'exists:governorates,id'],
            'period' => ['required', 'date_format:Y-m'],
        ] + array_diff_key($this->input->rules(), ['governorate_id' => true]);
    }

    /**
     * @throws AuthorizationException a governorate the user does not reach
     * @throws ValidationException a person filter without the permission to see persons
     */
    public function criteria(array $input, User $user): ExportCriteria
    {
        IntakeAccess::authorize($user, (int) $input['governorate_id']);
        $this->input->assertAllowed($user, $input);

        return new ExportCriteria(
            input: ['user_id' => $user->getKey()],
            query: $this->input->filters($input, IntakePeriod::fromMonth((string) $input['period'])),
        );
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values($this->headings());
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::COLUMN_KEYS;
    }

    public function columnHeadings(): array
    {
        return $this->headings();
    }

    /** The national id is text so its leading zero survives. */
    public function textColumns(ExportCriteria $criteria): array
    {
        return [array_search('national_id', self::COLUMN_KEYS, true)];
    }

    public function filterLabels(): array
    {
        return (array) __('intake.log_export.filters');
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        $filters = $this->filters($criteria);

        return array_filter([
            'governorate_id' => $filters->governorateId,
            'period' => IntakePeriod::toMonth($filters->period),
            'status' => $filters->status?->value,
            'batch_id' => $filters->batchId,
            'person' => $filters->person === null ? null : true,
            'created_by' => $filters->createdBy,
            'used_from' => $filters->usedFrom,
            'used_to' => $filters->usedTo,
        ], fn (mixed $value): bool => $value !== null);
    }

    /** @return Generator<int, list<string|int|null>> */
    public function rows(ExportCriteria $criteria): iterable
    {
        $filters = $this->filters($criteria);
        $hash = $filters->code !== null && $this->codec->isWellFormed($filters->code) ? $this->codec->hash($filters->code) : null;
        $now = CarbonImmutable::now();
        $governorate = $this->lookups->governorates()[$filters->governorateId] ?? '';
        $month = $filters->period->format('m-Y');
        $actor = User::query()->findOrFail((int) $criteria->input['user_id']);

        /** @var LazyCollection<int, IntakeTicket> $tickets */
        $tickets = LazyCollection::make($this->tickets->logForExport($filters, $now, $hash));

        foreach ($tickets->chunk(self::CHUNK) as $chunk) {
            $people = $this->people->load($actor, $chunk);

            foreach ($chunk as $ticket) {
                $person = $people->person($ticket->used_person_id);
                $status = IntakeTicketDisplayStatus::of($ticket->status, $ticket->expires_at, $now);

                yield [
                    $status->label(), $governorate, $month, $this->day($ticket->expires_at),
                    $people->user($ticket->created_by), $this->moment($ticket->created_at),
                    $person['name'] ?? null, $person['national_id'] ?? null,
                    $this->moment($ticket->used_at), $this->revoker($ticket, $people->user($ticket->revoked_by)),
                    $this->moment($ticket->revoked_at), $ticket->failed_attempts, $this->moment($ticket->last_failed_at), $ticket->note,
                ];
            }
        }
    }

    /** A ticket revoked by the failed attempts, not by a person, says so. */
    private function revoker(IntakeTicket $ticket, ?string $name): ?string
    {
        return $ticket->revoked_at !== null && $ticket->revoked_by === null ? (string) __('intake.log_export.automatic') : $name;
    }

    /** @return array<string, string> */
    private function headings(): array
    {
        return array_combine(self::COLUMN_KEYS, array_values((array) __('intake.log_export.columns')));
    }

    private function day(CarbonInterface $moment): string
    {
        return BusinessTime::fromUtc($moment)->format('d-m-Y');
    }

    private function moment(?CarbonInterface $moment): ?string
    {
        return $moment === null ? null : BusinessTime::fromUtc($moment)->format('d-m-Y H:i');
    }

    private function filters(ExportCriteria $criteria): IntakeTicketFilters
    {
        /** @var IntakeTicketFilters */
        return $criteria->query;
    }
}
