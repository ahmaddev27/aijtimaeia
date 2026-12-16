<?php

namespace App\Services\ExternalCases;

use App\Enums\AuditLogName;
use App\Enums\ExternalCaseStatus;
use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\Audit\AuditLogger;
use App\Support\DataVersion;
use App\Support\GovernorateAccess;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The committee's decision on a humanitarian case (#207): disburse or reject a case inside a batch, and the admin
 * revert back to the batch with a reason. Each move is one transaction that re-reads the row under a lock, re-checks
 * the governorate through GovernorateAccess (the super admin passes the policy, so this is the last gate), re-checks
 * the status and the batch, writes the fields and the audit row, and bumps the data version only after the commit.
 * Nothing is queued. The amount and currency are the ones entered with the request; a disbursement does not change them.
 */
class ExternalCaseDisbursementService
{
    private const LINE_FIELDS = ['budget_fund_id', 'budget_governorate_id'];

    public function __construct(
        private readonly ExternalCaseRepository $cases,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws ValidationException the case is not in a batch, not in the right status, or has no amount
     * @throws AuthorizationException another governorate's case, or a missing permission
     * @throws ModelNotFoundException
     */
    public function disburse(int $id, User $actor, ?int $budgetFundId = null, ?int $budgetGovernorateId = null): ExternalCase
    {
        return $this->transition($id, $actor, 'disburse', ExternalCaseStatus::Disbursed, null, fn (): array => [
            'disbursed_at' => now(),
            'disbursed_by' => $actor->getKey(),
            'budget_fund_id' => $budgetFundId,
            'budget_governorate_id' => $budgetGovernorateId,
        ]);
    }

    /** @throws ValidationException|AuthorizationException|ModelNotFoundException see disburse() */
    public function reject(int $id, User $actor, string $reason): ExternalCase
    {
        return $this->transition($id, $actor, 'reject', ExternalCaseStatus::Rejected, $reason, fn (): array => [
            'rejected_at' => now(),
            'rejected_by' => $actor->getKey(),
            'rejection_reason' => $reason,
        ]);
    }

    /** @throws ValidationException|AuthorizationException|ModelNotFoundException see disburse() */
    public function revert(int $id, User $actor, string $reason): ExternalCase
    {
        return $this->transition($id, $actor, 'revert', ExternalCaseStatus::InBatch, $reason, fn (): array => [
            'budget_fund_id' => null,
            'budget_governorate_id' => null,
            'disbursed_at' => null,
            'disbursed_by' => null,
            'rejected_at' => null,
            'rejected_by' => null,
            'rejection_reason' => null,
        ]);
    }

    /** @param  callable(): array<string, mixed>  $fields */
    private function transition(int $id, User $actor, string $ability, ExternalCaseStatus $to, ?string $reason, callable $fields): ExternalCase
    {
        return DB::transaction(function () use ($id, $actor, $ability, $to, $reason, $fields): ExternalCase {
            $case = $this->cases->lockById($id) ?? throw (new ModelNotFoundException)->setModel(ExternalCase::class, [$id]);

            GovernorateAccess::permits($actor, Permission::ExternalCasesAllGovernorates, (int) $case->governorate_id) || throw new AuthorizationException;
            Gate::forUser($actor)->authorize($ability, $case);
            // Checked under the lock: a second request for the same move sees the new status here and is refused.
            ExternalCaseDisbursementRules::assert($case, $to);

            $from = $case->status;
            $previous = $this->previousState($case);
            $changes = $fields();
            $this->cases->update($case, ['status' => $to->value, 'updated_by' => $actor->getKey()] + $changes);
            // The charged fund or governorate is audited as an old and a new value, so a disbursement shows which line it was charged to.
            $this->audit->statusTransition(
                AuditLogName::ExternalCase, $case, $from->value, $to->value, $reason, $previous,
                Arr::only($previous, self::LINE_FIELDS), Arr::only($changes, self::LINE_FIELDS),
            );
            DataVersion::bumpAfterCommit();

            return $case;
        });
    }

    /** @return array<string, mixed> what the move clears or replaces, as ids and moments only */
    private function previousState(ExternalCase $case): array
    {
        return [
            'batch_id' => $case->batch_id,
            'budget_fund_id' => $case->budget_fund_id,
            'budget_governorate_id' => $case->budget_governorate_id,
            'disbursed_by' => $case->disbursed_by,
            'disbursed_at' => $this->iso($case->disbursed_at),
            'rejected_by' => $case->rejected_by,
            'rejected_at' => $this->iso($case->rejected_at),
            'rejection_reason' => $case->rejection_reason,
        ];
    }

    private function iso(?CarbonInterface $moment): ?string
    {
        return $moment?->toIso8601String();
    }
}
