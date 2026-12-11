<?php

namespace App\Services\ExternalCases;

use App\Enums\AuditLogName;
use App\Enums\ExternalCaseStatus;
use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseBatchRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\Audit\AuditLogger;
use App\Services\OutgoingNumberService;
use App\Support\DataVersion;
use App\Support\GovernorateAccess;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a batch (كشف) from the approved requests of the user's governorate that are in no batch (#204 item 7).
 * One transaction: the chosen requests are re-read under a row lock (two users batching the same request cannot
 * both succeed: the second finds it already in a batch and is refused), the number is reserved last so its lock
 * stays short, the requests move to «بالكشف» in one statement, and the audit rows are written before the commit.
 * The data-version bump waits for the commit.
 */
class ExternalCaseBatchService
{
    /** A batch is one printed page set; this also bounds the audit rows one transaction writes. */
    public const MAX_CASES = 100;

    public function __construct(
        private readonly ExternalCaseRepository $cases,
        private readonly ExternalCaseBatchRepository $batches,
        private readonly OutgoingNumberService $numbers,
        private readonly AuditLogger $audit,
        private readonly ExternalCaseBatchGovernorate $governorates,
    ) {}

    /**
     * @param  list<int>  $caseIds
     * @param  ?int  $requestedGovernorate  the governorate a user who reaches all of them chose; others are locked to their own
     *
     * @throws ValidationException no governorate, no request, too many, or one of them is no longer available
     * @throws AuthorizationException the chosen governorate is not one the user reaches
     */
    public function create(array $caseIds, User $user, ?int $requestedGovernorate = null): ExternalCaseBatch
    {
        $ids = array_values(array_unique(array_map('intval', $caseIds)));
        $governorateId = $this->governorateOf($user, $requestedGovernorate);
        $this->assertSize($ids);

        return DB::transaction(function () use ($ids, $governorateId, $user): ExternalCaseBatch {
            $locked = $this->cases->lockApprovedUnbatched($ids, $governorateId);
            count($locked) === count($ids) || throw ValidationException::withMessages(['case_ids' => __('external_cases.batch.unavailable')]);

            $number = $this->numbers->next(CarbonImmutable::now(), OutgoingNumberService::EXTERNAL_BATCH_SEQUENCE);
            $batch = $this->batches->create([
                'batch_number' => $number->number,
                'batch_year' => $number->year,
                'governorate_id' => $governorateId,
                'created_by' => $user->getKey(),
            ]);

            $this->cases->assignToBatch($ids, (int) $batch->getKey(), (int) $user->getKey());
            $this->record($batch, $locked);
            DataVersion::bumpAfterCommit();

            return $batch;
        });
    }

    /** A batch is for one governorate the user reaches: their own, or the one a user with all governorates chose. */
    private function governorateOf(User $user, ?int $requested): int
    {
        $governorateId = $this->governorates->resolve($user, $requested)
            ?? throw ValidationException::withMessages(['governorate_id' => __('external_cases.batch.no_governorate')]);

        GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, $governorateId) || throw new AuthorizationException;

        return $governorateId;
    }

    /** @param list<int> $ids */
    private function assertSize(array $ids): void
    {
        if ($ids === []) {
            throw ValidationException::withMessages(['case_ids' => __('external_cases.batch.none_selected')]);
        }

        count($ids) <= self::MAX_CASES
            || throw ValidationException::withMessages(['case_ids' => __('external_cases.batch.too_many', ['max' => self::MAX_CASES])]);
    }

    /** @param Collection<int, ExternalCase> $locked */
    private function record(ExternalCaseBatch $batch, Collection $locked): void
    {
        $this->audit->created(AuditLogName::ExternalCase, $batch, [
            'batch_number' => $batch->batch_number,
            'batch_year' => $batch->batch_year,
            'governorate_id' => $batch->governorate_id,
        ]);

        foreach ($locked as $case) {
            $this->audit->statusTransition(
                AuditLogName::ExternalCase, $case, ExternalCaseStatus::GovernorateApproved->value, ExternalCaseStatus::InBatch->value,
                null, [], ['batch_id' => null], ['batch_id' => $batch->getKey()],
            );
        }
    }
}
