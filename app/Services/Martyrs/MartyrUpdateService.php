<?php

namespace App\Services\Martyrs;

use App\Enums\AuditLogName;
use App\Enums\MartyrLinkStatus;
use App\Enums\MartyrUpdateStatus;
use App\Exceptions\MartyrSubmissionRefused;
use App\Models\Martyr;
use App\Models\MartyrUpdate;
use App\Repositories\Contracts\MartyrRepository;
use App\Repositories\Contracts\MartyrUpdateRepository;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one update of a family and the staff decision on it. The record changes on approval only; a rejection leaves it
 * as it was, and in both cases the link stays closed. The martyr row is locked first in every transaction, so two
 * submits or two decisions cannot both win. The audit entries hold ids and statuses, never values.
 */
class MartyrUpdateService
{
    public function __construct(
        private readonly MartyrRepository $martyrs,
        private readonly MartyrUpdateRepository $updates,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws MartyrSubmissionRefused */
    public function submit(int $martyrId, MartyrFormData $data): void
    {
        try {
            DB::transaction(function () use ($martyrId, $data): void {
                $martyr = $this->martyrs->lockById($martyrId);
                $martyr?->link_status === MartyrLinkStatus::Open || throw new MartyrSubmissionRefused;

                $this->updates->create(['martyr_id' => $martyrId, 'status' => MartyrUpdateStatus::Pending, 'data' => $data->toArray()]);
                $this->move($martyr, MartyrLinkStatus::Pending);
            });
        } catch (UniqueConstraintViolationException) {
            throw new MartyrSubmissionRefused;
        }
    }

    /** @throws ValidationException when the update was already decided */
    public function approve(int $updateId, int $reviewerId): void
    {
        DB::transaction(function () use ($updateId, $reviewerId): void {
            [$martyr, $update] = $this->lockPending($updateId);
            $data = MartyrFormData::fromArray($update->data);

            $this->martyrs->update($martyr, [...$data->fields, 'updated_by' => $reviewerId]);
            $this->martyrs->replaceRelatives($martyr, $data->relativeRows());
            $this->decide($update, MartyrUpdateStatus::Approved, $reviewerId, null);
            $this->move($martyr, MartyrLinkStatus::Closed);
        });
    }

    /** @throws ValidationException when the update was already decided */
    public function reject(int $updateId, int $reviewerId, string $note): void
    {
        DB::transaction(function () use ($updateId, $reviewerId, $note): void {
            [$martyr, $update] = $this->lockPending($updateId);

            $this->decide($update, MartyrUpdateStatus::Rejected, $reviewerId, $note);
            $this->move($martyr, MartyrLinkStatus::Rejected);
        });
    }

    /** @return array{0: Martyr, 1: MartyrUpdate} */
    private function lockPending(int $updateId): array
    {
        $found = $this->updates->find($updateId) ?? throw (new ModelNotFoundException)->setModel(MartyrUpdate::class, [$updateId]);
        $martyr = $this->martyrs->lockById($found->martyr_id) ?? throw (new ModelNotFoundException)->setModel(Martyr::class);
        $update = $this->updates->lockById($updateId);

        if ($update?->status !== MartyrUpdateStatus::Pending) {
            throw ValidationException::withMessages(['update' => (string) __('martyrs.errors.already_decided')]);
        }

        return [$martyr, $update];
    }

    private function decide(MartyrUpdate $update, MartyrUpdateStatus $status, int $reviewerId, ?string $note): void
    {
        $this->updates->update($update, [
            'status' => $status, 'review_note' => $note, 'reviewed_by' => $reviewerId, 'reviewed_at' => CarbonImmutable::now(),
        ]);
    }

    private function move(Martyr $martyr, MartyrLinkStatus $to): void
    {
        $from = $martyr->link_status;
        $this->martyrs->update($martyr, ['link_status' => $to]);
        $this->audit->statusChanged(AuditLogName::Martyr, $martyr, $from->value, $to->value);
    }
}
