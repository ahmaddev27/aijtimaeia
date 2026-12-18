<?php

namespace App\Services\Correspondences;

use App\Enums\AuditLogName;
use App\Enums\CorrespondenceKind;
use App\Enums\ExternalCaseStatus;
use App\Models\Correspondence;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\Audit\AuditLogger;
use App\Services\ExternalCases\ExternalCasePresenter;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates the individual correspondence of a humanitarian case, the twin of CorrespondenceService for studies. One
 * transaction: the case is re-read under a row lock (only its id comes from the client), its rules are checked on
 * what was read, and the shared LetterIssueService reserves the number last. Only a disbursed case has a letter, and
 * only one current letter: a case that has it is printed again, not lettered again.
 */
class ExternalCaseCorrespondenceService
{
    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly ExternalCaseRepository $cases,
        private readonly LetterIssueService $issuer,
        private readonly AuditLogger $audit,
        private readonly ExternalCasePresenter $presenter,
    ) {}

    /** @throws ValidationException the case is not disbursed, has its letter, has no gender, or the letter settings are not ready */
    public function create(int $caseId, User $user): Correspondence
    {
        $this->assertReady();

        return DB::transaction(function () use ($caseId, $user): Correspondence {
            $case = $this->lockDisbursed($caseId);
            $this->assertNoCurrentLetter($case);
            $snapshot = $case->person_snapshot;
            if (! ExternalCaseLetterStateService::hasGender($snapshot)) {
                throw $this->refused('gender_missing_case');
            }

            $letter = $this->issuer->issue(
                CorrespondenceKind::Individual,
                (int) $case->governorate_id,
                $case->currency ?? throw $this->refused('external_unavailable'),
                (string) $case->amount,
                1,
                LetterReason::from($case->case_description),
                $user,
            );

            $this->letters->addExternalCases((int) $letter->getKey(), [$this->pivotRow($case, $snapshot)]);
            $this->audit->created(AuditLogName::Correspondence, $letter, [
                'kind' => CorrespondenceKind::Individual->value,
                'outgoing_number' => $letter->outgoing_number,
                'outgoing_year' => $letter->outgoing_year,
                'studies_count' => 1,
                'external_case_ids' => (string) $case->getKey(),
            ]);

            return $letter;
        });
    }

    /** The table may be missing until the owner runs the migration, and the letter needs its recipient. */
    private function assertReady(): void
    {
        $this->letters->externalLettersAvailable() || throw $this->refused('external_not_ready');
        $this->issuer->isRecipientSet() || throw $this->refused('recipient_unset');
    }

    private function lockDisbursed(int $caseId): ExternalCase
    {
        $case = $this->cases->lockById($caseId) ?? throw (new ModelNotFoundException)->setModel(ExternalCase::class, [$caseId]);

        ($case->status === ExternalCaseStatus::Disbursed && $case->amount !== null)
            || throw $this->refused('external_unavailable');

        return $case;
    }

    /** The locking read sees the latest committed rows, so a request that waited sees the letter the other one made. */
    private function assertNoCurrentLetter(ExternalCase $case): void
    {
        $current = $this->letters->currentExternalLetters([(int) $case->getKey()], lock: true);

        if (isset($current[(int) $case->getKey()])) {
            throw ValidationException::withMessages(['external_case' => __('correspondences.errors.has_external_letter', [
                'case' => $this->presenter->number($case),
                'letter' => $current[(int) $case->getKey()]['number'],
            ])]);
        }
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array{external_case_id: int, amount: string, currency: string, full_name: string, national_id: string, phone: string|null, gender: string|null}
     */
    private function pivotRow(ExternalCase $case, array $snapshot): array
    {
        return [
            'external_case_id' => (int) $case->getKey(),
            'amount' => (string) $case->amount,
            'currency' => (string) $case->currency?->value,
            'full_name' => (string) ($snapshot['full_name'] ?? ''),
            'national_id' => (string) ($snapshot['national_id'] ?? ''),
            'phone' => $this->nullable($snapshot['phone'] ?? null),
            'gender' => $this->nullable($snapshot['gender'] ?? null),
        ];
    }

    private function nullable(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : (string) $value;
    }

    private function refused(string $key): ValidationException
    {
        return ValidationException::withMessages(['external_case' => __('correspondences.errors.'.$key)]);
    }
}
