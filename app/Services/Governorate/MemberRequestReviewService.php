<?php

namespace App\Services\Governorate;

use App\Enums\AuditLogName;
use App\Enums\MemberRequestStatus;
use App\Models\MemberRequest;
use App\Models\User;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The governorate's decision on a request of its own governorate (#255): accept, or reject with a reason. The row is
 * read under a lock, so two clicks cannot decide twice, and a request that already travels in a letter is final.
 * A rejection frees the member's identity (`active_person_id`) so they may ask again; an acceptance keeps it.
 */
class MemberRequestReviewService
{
    public const MAX_REASON = 500;

    public function __construct(
        private readonly MemberRequestRepository $requests,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws ModelNotFoundException the request is not of the account's governorate */
    public function approve(User $account, int $id): MemberRequest
    {
        return $this->decide($account, $id, MemberRequestStatus::Approved, null);
    }

    /** @throws ModelNotFoundException the request is not of the account's governorate */
    public function reject(User $account, int $id, string $reason): MemberRequest
    {
        return $this->decide($account, $id, MemberRequestStatus::Rejected, trim($reason));
    }

    private function decide(User $account, int $id, MemberRequestStatus $to, ?string $reason): MemberRequest
    {
        $governorateId = $account->portalGovernorateId();

        return DB::transaction(function () use ($account, $id, $governorateId, $to, $reason): MemberRequest {
            $request = $this->requests->lockForGovernorate($id, $governorateId)
                ?? throw (new ModelNotFoundException)->setModel(MemberRequest::class, [$id]);
            $this->assertOpen($request);
            $from = $request->status;

            $this->requests->update($request, [
                'status' => $to,
                'reviewed_by' => $account->getKey(),
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
                ...($to === MemberRequestStatus::Rejected ? ['active_person_id' => null] : []),
            ]);
            $this->audit->statusTransition(AuditLogName::Intake, $request, $from->value, $to->value, $reason, []);

            return $request;
        });
    }

    /** @throws ValidationException it was decided or sent already */
    private function assertOpen(MemberRequest $request): void
    {
        $request->letter_id === null || throw ValidationException::withMessages(['decision' => __('governorate_letters.review.already_sent')]);
        $request->status === MemberRequestStatus::Pending || throw ValidationException::withMessages(['decision' => __('governorate_letters.review.already_decided')]);
    }
}
