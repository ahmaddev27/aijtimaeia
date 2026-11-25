<?php

namespace App\Services;

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Services\Audit\AuditLogger;
use App\Support\DataVersion;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deleting (and editing) a study, allowed while it is pending only.
 *
 * The row is locked and its status re-checked inside the transaction, because a status change
 * (disburse, reject) can race with an edit. The audit entry and the data-version bump belong to
 * the same transaction and are never queued.
 */
class CaseStudyEditService
{
    public function __construct(
        private readonly CaseStudyEditRepository $studies,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Soft-deletes a pending study. Its outgoing number stays reserved: the unique index covers deleted rows
     * and the sequence never goes back.
     *
     * @throws ValidationException when the study is disbursed or rejected
     * @throws ModelNotFoundException when it does not exist
     */
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $study = $this->lockPending($id, 'not_pending_delete');

            $this->studies->delete($study);
            $this->audit->deleted(AuditLogName::CaseStudy, $study);
            DataVersion::bumpAfterCommit();
        });
    }

    /**
     * @throws ValidationException
     * @throws ModelNotFoundException
     */
    private function lockPending(int $id, string $errorKey): CaseStudy
    {
        $study = $this->studies->lockById($id) ?? throw (new ModelNotFoundException)->setModel(CaseStudy::class, [$id]);

        if ($study->status !== CaseStudyStatus::Pending) {
            throw ValidationException::withMessages(['status' => __('case_studies.errors.'.$errorKey)]);
        }

        return $study;
    }
}
