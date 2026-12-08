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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The governorate's decision on a request (#204 item 5): approved, or not approved with a mandatory reason. The
 * decision can change while the request is in no batch; once it is in a batch it is locked. Every check runs on the
 * row re-read under a lock inside one transaction, the audit row is written in the same transaction, and the
 * data-version bump waits for the commit. The policy lets the super admin through, so this service is the last gate.
 */
class ExternalCaseDecisionService
{
    public function __construct(
        private readonly ExternalCaseRepository $cases,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  string|null  $note  the reason; required for a decline, dropped for an approval
     *
     * @throws ValidationException the decision is not allowed from the current stage, or a decline has no reason
     * @throws AuthorizationException the request belongs to a governorate the user does not reach
     * @throws ModelNotFoundException
     */
    public function decide(int $id, ExternalCaseStatus $decision, ?string $note, User $user): ExternalCase
    {
        $reason = $decision === ExternalCaseStatus::GovernorateDeclined ? trim((string) $note) : null;
        $reason !== '' || throw ValidationException::withMessages(['note' => __('external_cases.decision.note_required')]);

        return DB::transaction(function () use ($id, $decision, $reason, $user): ExternalCase {
            $case = $this->cases->lockById($id) ?? throw (new ModelNotFoundException)->setModel(ExternalCase::class, [$id]);

            GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, (int) $case->governorate_id) || throw new AuthorizationException;
            $this->assertCanDecide($case, $decision);

            $from = $case->status;
            $previous = ['reviewed_at' => $case->reviewed_at?->toDateTimeString(), 'reviewed_by' => $case->reviewed_by, 'review_note' => $case->review_note];

            $this->cases->update($case, [
                'status' => $decision->value,
                'reviewed_at' => now(),
                'reviewed_by' => $user->getKey(),
                'review_note' => $reason,
                'updated_by' => $user->getKey(),
            ]);

            $this->audit->statusTransition(AuditLogName::ExternalCase, $case, $from->value, $decision->value, $reason, $previous);
            DataVersion::bumpAfterCommit();

            return $case;
        });
    }

    /** @throws ValidationException */
    private function assertCanDecide(ExternalCase $case, ExternalCaseStatus $decision): void
    {
        if ($case->batch_id !== null || $case->status === ExternalCaseStatus::InBatch) {
            throw ValidationException::withMessages(['decision' => __('external_cases.decision.locked')]);
        }

        $case->status->canTransitionTo($decision)
            || throw ValidationException::withMessages(['decision' => __('external_cases.decision.not_allowed')]);
    }
}
