<?php

namespace App\Services\Governorate;

use App\Enums\AuditLogName;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\User;
use App\Repositories\Contracts\GovernorateLetterRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use App\Services\OutgoingNumberService;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends the letter of a governorate to the committee (#255). One transaction: the chosen requests are re-read under a
 * row lock and must all be approved, of this governorate and in no letter (two sends of one request cannot both win:
 * the second finds it taken and is refused with nothing saved), the letter number comes from the governorate's own
 * yearly series, the names are frozen into the letter, and the requests are tied to it. Each request also becomes a
 * pending case study of the committee in the same transaction (#211), so nothing in a sent letter is left half done.
 * That takes the lock of the case-study number series until the commit: LetterStudyService keeps the work under it to a
 * fixed handful of statements, and the audit entries here are written in bulk too. They are written before the commit.
 */
class GovernorateLetterService
{
    /** A letter is one printed page set; this also bounds the audit rows one transaction writes. */
    public const MAX_REQUESTS = 100;

    public const MAX_NOTE = 1000;

    public function __construct(
        private readonly MemberRequestRepository $requests,
        private readonly GovernorateLetterRepository $letters,
        private readonly OutgoingNumberService $numbers,
        private readonly LetterSnapshotBuilder $snapshots,
        private readonly LetterStudyService $studies,
        private readonly LookupMapCache $lookups,
        private readonly AuditLogger $audit,
    ) {}

    /** The cached map first; a stale map falls back to the account's own governorate row, so a letter never freezes an empty name. */
    private function governorateName(User $account, int $governorateId): string
    {
        return $this->lookups->governorates()[$governorateId] ?? $account->loadMissing('governorate')->governorate->name;
    }

    /**
     * @param  list<int>  $requestIds
     *
     * @throws ValidationException none chosen, too many, or one is no longer available
     */
    public function send(User $account, array $requestIds, ?string $note): GovernorateLetter
    {
        $ids = array_values(array_unique(array_map('intval', $requestIds)));
        $governorateId = $account->portalGovernorateId();
        $this->assertSize($ids);

        return DB::transaction(function () use ($account, $ids, $governorateId, $note): GovernorateLetter {
            $locked = $this->requests->lockApprovedUnsent($ids, $governorateId);
            count($locked) === count($ids) || throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.unavailable')]);

            $moment = CarbonImmutable::now();
            $number = $this->numbers->next($moment, OutgoingNumberService::governorateLetterSequence($governorateId));
            $letter = $this->letters->create([
                'governorate_id' => $governorateId,
                'letter_number' => $number->number,
                'letter_year' => $number->year,
                'letter_date' => BusinessTime::fromUtc($moment)->toDateString(),
                'governorate_name' => $this->governorateName($account, $governorateId),
                'account_name' => $account->name,
                'note' => filled($note) ? trim((string) $note) : null,
                'requests_count' => count($ids),
                'snapshot' => $this->snapshots->rows($locked),
                'created_by' => $account->getKey(),
            ]);

            $this->requests->assignToLetter($ids, (int) $letter->getKey()) === count($ids)
                || throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.unavailable')]);
            $studies = $this->studies->create($letter, $locked, $ids, $account, $moment);
            $this->record($letter, $locked, $studies);
            DataVersion::bumpAfterCommit();

            return $letter;
        });
    }

    /** @param list<int> $ids */
    private function assertSize(array $ids): void
    {
        if ($ids === []) {
            throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.none_selected')]);
        }

        count($ids) <= self::MAX_REQUESTS
            || throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.too_many', ['max' => self::MAX_REQUESTS])]);
    }

    /**
     * @param  Collection<int, MemberRequest>  $locked
     * @param  array<int, int>  $studies  request id => study id
     */
    private function record(GovernorateLetter $letter, Collection $locked, array $studies): void
    {
        $this->audit->created(AuditLogName::Intake, $letter, [
            'governorate_id' => $letter->governorate_id,
            'letter_number' => $letter->letter_number,
            'letter_year' => $letter->letter_year,
            'requests_count' => $letter->requests_count,
        ]);

        $this->audit->relatedMany(AuditLogName::Intake, $locked->map(fn (MemberRequest $request): array => [
            $request,
            ['letter_id' => null, 'case_study_id' => null],
            ['letter_id' => $letter->getKey(), 'case_study_id' => $studies[$request->getKey()]],
        ])->values()->all());
    }
}
