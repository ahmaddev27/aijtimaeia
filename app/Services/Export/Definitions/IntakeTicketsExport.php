<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Intake\IntakeAccess;
use App\Services\Intake\IntakeTicketExportFilters;
use App\Services\Intake\TicketCodeCodec;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;
use App\Support\IntakePeriod;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The active, unexpired tickets of one governorate and month, for handing out (FR-INT-06). The numbers are decrypted
 * row by row while streaming and reach the file only; the audit entry keeps the filter keys and the row count.
 */
final class IntakeTicketsExport extends ExcelOnlyDefinition
{
    public const KEY = 'intake_tickets';

    private const COLUMN_KEYS = ['ticket_code', 'governorate', 'period', 'expires_at', 'note'];

    public function __construct(
        private readonly IntakeTicketRepository $tickets,
        private readonly TicketCodeCodec $codec,
        private readonly LookupMapCache $lookups,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('intake.export.table');
    }

    public function fileStem(): string
    {
        return 'intake-tickets';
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
        ];
    }

    /** @throws AuthorizationException a governorate the user does not reach */
    public function criteria(array $input, User $user): ExportCriteria
    {
        IntakeAccess::authorize($user, (int) $input['governorate_id']);

        return new ExportCriteria(query: new IntakeTicketExportFilters(
            (int) $input['governorate_id'],
            IntakePeriod::fromMonth((string) $input['period']),
        ));
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values((array) __('intake.export.columns'));
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::COLUMN_KEYS;
    }

    public function columnHeadings(): array
    {
        return array_combine(self::COLUMN_KEYS, array_values((array) __('intake.export.columns')));
    }

    /** The number is text so a leading zero survives. */
    public function textColumns(ExportCriteria $criteria): array
    {
        return [0];
    }

    public function filterLabels(): array
    {
        return (array) __('intake.export.filters');
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        $filters = $this->filters($criteria);

        return ['governorate_id' => $filters->governorateId, 'period' => IntakePeriod::toMonth($filters->period)];
    }

    /** @return Generator<int, list<string|null>> */
    public function rows(ExportCriteria $criteria): iterable
    {
        $filters = $this->filters($criteria);
        $governorate = $this->lookups->governorates()[$filters->governorateId] ?? '';
        $month = $filters->period->format('m-Y');

        foreach ($this->tickets->activeForExport($filters->governorateId, IntakePeriod::toDate($filters->period), CarbonImmutable::now()) as $ticket) {
            yield [
                $this->codec->decrypt($ticket->code_encrypted),
                $governorate,
                $month,
                BusinessTime::fromUtc($ticket->expires_at)->format('d-m-Y'),
                $ticket->note,
            ];
        }
    }

    private function filters(ExportCriteria $criteria): IntakeTicketExportFilters
    {
        /** @var IntakeTicketExportFilters */
        return $criteria->query;
    }
}
