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
 * Every request carries the amount and currency the governorate proposes for it (#373): frozen into the letter and kept
 * on the study, never counted as spent.
 * That takes the lock of the case-study number series until the commit: LetterStudyService keeps the work under it to a
 * fixed handful of statements, and the audit entries here are written in bulk too. They are written before the commit.
 */
class GovernorateLetterService
{
    /** A letter is one printed page set; this also bounds the audit rows one transaction writes. */
    public const MAX_REQUESTS = 100;

    public const MAX_NOTE = 1000;

    /** Two saves may wait for each other on the month check and the number series; the loser runs once more. */
    private const DEADLOCK_ATTEMPTS = 2;

    public function __construct(
        private readonly MemberRequestRepository $requests,
        private readonly GovernorateLetterRepository $letters,
        private readonly OutgoingNumberService $numbers,
        private readonly LetterSnapshotBuilder $snapshots,
        private readonly LetterStudyService $studies,
        private readonly ProposedTotals $totals,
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
     * @param  list<array{amount: string, currency: string}>  $proposals  one per request, in the order of $requestIds
     *
     * @throws ValidationException none chosen, too many, one is no longer available, or a request has no proposed amount
     */
    public function send(User $account, array $requestIds, ?string $note, array $proposals): GovernorateLetter
    {
        $ids = array_values(array_unique(array_map('intval', $requestIds)));
        $governorateId = $account->portalGovernorateId();
        $this->assertSize($ids);
        $byRequest = $this->proposalsByRequest($requestIds, $proposals);

        return DB::transaction(function () use ($account, $ids, $governorateId, $note, $byRequest): GovernorateLetter {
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
                'snapshot' => $this->snapshots->rows($locked, $byRequest),
                'created_by' => $account->getKey(),
            ]);

            $this->requests->assignToLetter($ids, (int) $letter->getKey()) === count($ids)
                || throw ValidationException::withMessages(['request_ids' => __('governorate_letters.send.unavailable')]);
            $studies = $this->studies->create($letter, $locked, $ids, $account, $moment, $byRequest);
            $this->record($letter, $locked, $studies);
            DataVersion::bumpAfterCommit();

            return $letter;
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * Pairs each request with its proposal by place. A request without one is refused here too, so the rule holds for
     * every caller of the service and not only for the form.
     *
     * @param  list<int>  $requestIds
     * @param  list<array{amount: string, currency: string}>  $proposals
     * @return array<int, array{amount: string, currency: string}> request id => proposal
     *
     * @throws ValidationException a request has no amount or currency
     */
    private function proposalsByRequest(array $requestIds, array $proposals): array
    {
        $byRequest = [];

        foreach ($requestIds as $index => $id) {
            $proposal = $proposals[$index] ?? ['amount' => '', 'currency' => ''];
            filled($proposal['amount']) && filled($proposal['currency'])
                || throw ValidationException::withMessages([
                    'proposals' => __('governorate_letters.proposal.missing'),
                    "proposals.{$index}.amount" => __('governorate_letters.proposal.missing'),
                ]);
            $byRequest[(int) $id] = $proposal;
        }

        return $byRequest;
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
            'proposed_totals' => $this->totals->ofRows($letter->snapshot),
        ]);

        $this->audit->relatedMany(AuditLogName::Intake, $locked->map(fn (MemberRequest $request): array => [
            $request,
            ['letter_id' => null, 'case_study_id' => null],
            ['letter_id' => $letter->getKey(), 'case_study_id' => $studies[$request->getKey()]],
        ])->values()->all());
    }
}
