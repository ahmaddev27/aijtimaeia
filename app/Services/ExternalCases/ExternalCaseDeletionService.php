<?php

namespace App\Services\ExternalCases;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Repositories\Contracts\ExternalCaseBatchRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\Audit\AuditLogger;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a humanitarian case in any status. A disbursed one needs a reason: it simply drops out of the spend of the
 * month it was disbursed in, so the amount goes back to its budget by itself, and its letter is deleted with it (a
 * letter that holds other cases too is never deleted). A case in a batch only leaves it: the batch keeps its number
 * and its other cases, and is deleted too when this was its last case. The row is locked (the batch first, so two
 * deletes of its last two cases cannot both think the other one remains), and the letter, the batch, the audit entry
 * and the data-version bump belong to the same transaction. The outgoing numbers stay reserved.
 *
 * Lock order: the case, then its batch. `batchHasCases` must stay a plain, non-locking read made after the batch
 * lock: the second of two concurrent deletes waits on the batch lock, and its plain read then sees the first one's
 * commit. A locking read there would deadlock the two deletes, and a plain read made before the batch lock would see
 * a stale count and leave an empty batch behind.
 */
class ExternalCaseDeletionService
{
    public const REASON_MAX = 500;

    public function __construct(
        private readonly ExternalCaseRepository $cases,
        private readonly ExternalCaseBatchRepository $batches,
        private readonly CorrespondenceRepository $letters,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws AuthorizationException when a disbursed case is deleted without the permission to revert a disbursement
     * @throws ValidationException when a disbursed case has no reason, or its letter holds other cases
     * @throws ModelNotFoundException when it does not exist
     */
    public function delete(int $id, User $actor, ?string $reason): void
    {
        DB::transaction(function () use ($id, $actor, $reason): void {
            $case = $this->cases->lockById($id) ?? throw (new ModelNotFoundException)->setModel(ExternalCase::class, [$id]);
            // Re-checked on the locked row: the case may have been disbursed after the page loaded.
            Gate::forUser($actor)->authorize('delete', $case);
            $batch = $case->batch_id === null ? null : $this->batches->lockById((int) $case->batch_id);
            $reason = $this->reasonFor($reason, $case->status === ExternalCaseStatus::Disbursed);
            $letters = $this->ownLetters($case);

            $this->letters->deleteMany(array_column($letters, 'id'));
            $this->cases->update($case, ['batch_id' => null]);
            $this->cases->delete($case);
            $emptied = $batch !== null && ! $this->cases->batchHasCases((int) $batch->getKey());
            if ($batch !== null && $emptied) {
                $this->batches->delete($batch);
            }

            $this->audit->event(AuditLogName::ExternalCase, AuditEvent::Deleted, $case, $this->facts($case, $reason, $batch, $emptied, $letters));
            DataVersion::bumpAfterCommit();
        });
    }

    /** @throws ValidationException */
    private function reasonFor(?string $reason, bool $disbursed): ?string
    {
        $reason = trim((string) $reason);

        if ($reason === '' && $disbursed) {
            throw ValidationException::withMessages(['reason' => __('external_cases.delete.reason_required')]);
        }

        return $reason === '' ? null : $reason;
    }

    /**
     * @return list<array{id: int, number: string, date: string, cases: int}>
     *
     * @throws ValidationException
     */
    private function ownLetters(ExternalCase $case): array
    {
        if (! $this->letters->externalLettersAvailable()) {
            return [];
        }

        $letters = $this->letters->lettersOfExternalCase((int) $case->getKey());
        $shared = collect($letters)->first(fn (array $letter): bool => $letter['cases'] > 1);

        if ($shared !== null) {
            throw ValidationException::withMessages(['status' => __('external_cases.delete.letter_shared', ['number' => $shared['number']])]);
        }

        return $letters;
    }

    /** The batch's date as its own page shows it: the creation moment in the organization's day. */
    private function batchDate(ExternalCaseBatch $batch): string
    {
        return $batch->created_at === null ? '' : BusinessTime::fromUtc($batch->created_at)->format('d-m-Y');
    }

    /**
     * What the audit keeps of the delete: the reason, the status, the money and where it was paid from, the number and
     * date of the batch it left (and whether that went too), and the number and date of each deleted letter.
     *
     * @param  list<array{id: int, number: string, date: string, cases: int}>  $letters
     * @return array<string, mixed>
     */
    private function facts(ExternalCase $case, ?string $reason, ?ExternalCaseBatch $batch, bool $batchDeleted, array $letters): array
    {
        return array_filter([
            'reason' => $reason,
            'status' => $case->status->value,
            'amount' => $case->amount,
            'currency' => $case->currency?->value,
            'budget_fund_id' => $case->budget_fund_id,
            'budget_governorate_id' => $case->budget_fund_id === null && $case->amount !== null ? ($case->budget_governorate_id ?? $case->governorate_id) : null,
            'batch' => $batch === null ? null : $batch->batch_number.'/'.$batch->batch_year.' ('.$this->batchDate($batch).')',
            'batch_deleted' => $batch === null ? null : $batchDeleted,
            'letters' => array_map(fn (array $letter): string => $letter['number'].' ('.Carbon::parse($letter['date'])->format('d-m-Y').')', $letters),
        ], fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
