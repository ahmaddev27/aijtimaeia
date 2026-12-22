<?php

namespace App\Services\CaseStudies;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Services\Audit\AuditLogger;
use App\Support\DataVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a study in any status. A disbursed one needs a reason: it simply drops out of the spend of the month it
 * was disbursed in, so the amount goes back to its budget and the carry-over grows by itself, and its letter is
 * deleted with it (a letter that holds other studies too is never deleted). The row is locked, the letter, the
 * audit entry and the data-version bump belong to the same transaction. The outgoing numbers stay reserved.
 */
class CaseStudyDeletionService
{
    public const REASON_MAX = 500;

    public function __construct(
        private readonly CaseStudyEditRepository $studies,
        private readonly CorrespondenceRepository $letters,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws AuthorizationException when a disbursed study is deleted without the permission to revert a disbursement
     * @throws ValidationException when a disbursed study has no reason, or its letter holds other studies
     * @throws ModelNotFoundException when it does not exist
     */
    public function delete(int $id, User $actor, ?string $reason): void
    {
        DB::transaction(function () use ($id, $actor, $reason): void {
            $study = $this->studies->lockById($id) ?? throw (new ModelNotFoundException)->setModel(CaseStudy::class, [$id]);
            $this->deleteLocked($study, $actor, $reason);
            DataVersion::bumpAfterCommit();
        });
    }

    /**
     * The delete of a study the caller has already locked, inside the caller's transaction: it checks first and
     * writes only when every check passed, so a refusal leaves nothing behind. The caller bumps the data version.
     * With `$letters` null the study's own letters are read, checked and deleted here; a caller that passes them (the
     * bulk delete, which read and checks all of them in one query) deletes the letters itself and only gets them in the audit entry.
     *
     * @param  list<array{id: int, number: string, date: string, studies: int}>|null  $letters
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function deleteLocked(CaseStudy $study, User $actor, ?string $reason, ?array $letters = null): void
    {
        Gate::forUser($actor)->authorize('delete', $study);

        $disbursed = $study->status === CaseStudyStatus::Disbursed;
        $reason = $this->reasonFor($reason, $disbursed);
        $own = $letters === null;
        $letters ??= $disbursed ? $this->ownLetters($study) : [];

        $own && $this->letters->deleteMany(array_column($letters, 'id'));
        $this->studies->delete($study);
        $this->audit->event(AuditLogName::CaseStudy, AuditEvent::Deleted, $study, $this->facts($study, $reason, $letters));
    }

    /** @throws ValidationException */
    private function reasonFor(?string $reason, bool $disbursed): ?string
    {
        $reason = trim((string) $reason);

        if ($reason === '' && $disbursed) {
            throw ValidationException::withMessages(['reason' => __('case_studies.delete.reason_required')]);
        }

        return $reason === '' ? null : $reason;
    }

    /**
     * @return list<array{id: int, number: string, date: string, studies: int}>
     *
     * @throws ValidationException
     */
    private function ownLetters(CaseStudy $study): array
    {
        $letters = $this->letters->lettersOfStudy($study->id);
        $shared = collect($letters)->first(fn (array $letter): bool => $letter['studies'] > 1);

        if ($shared !== null) {
            throw ValidationException::withMessages(['status' => __('case_studies.delete.letter_shared', ['number' => $shared['number']])]);
        }

        return $letters;
    }

    /**
     * What the audit keeps of the delete: the reason, the money and where it was paid from, and the number and date
     * of each deleted letter, since the letter itself is gone.
     *
     * @param  list<array{id: int, number: string, date: string, studies: int}>  $letters
     * @return array<string, mixed>
     */
    private function facts(CaseStudy $study, ?string $reason, array $letters): array
    {
        return array_filter([
            'reason' => $reason,
            'status' => $study->status->value,
            'amount' => $study->amount,
            'currency' => $study->currency?->value,
            'budget_fund_id' => $study->budget_fund_id,
            'budget_governorate_id' => $study->budget_fund_id === null && $study->amount !== null ? ($study->budget_governorate_id ?? $study->governorate_id) : null,
            'letters' => array_map(fn (array $letter): string => $letter['number'].' ('.Carbon::parse($letter['date'])->format('d-m-Y').')', $letters),
        ], fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
