<?php

namespace App\Services\Governorate\Cases;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MemberRequestSource;
use App\Models\User;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\CaseStudies\CaseImportReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Excel import of a governorate's own cases (#263). The file is read from the path of the upload and never stored.
 * `preview()` only reads and checks. `import()` reads and checks the same file again and writes every row, accepted at
 * once, in one transaction, or nothing. Differences from the registry never change it: they open review items.
 */
class GovernorateCaseImportService
{
    public function __construct(
        private readonly CaseImportReader $reader,
        private readonly GovernorateCaseImportAnalyzer $analyzer,
        private readonly GovernorateCaseAttributes $attributes,
        private readonly GovernorateCaseReviews $reviews,
        private readonly GovernorateCaseLock $lock,
        private readonly MemberRequestRepository $requests,
        private readonly DataReviewRepository $dataReviews,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @return array{hash: string, plan: CaseImportPlan} the SHA-256 of the file is what the confirm request must send back
     */
    public function preview(User $account, string $path): array
    {
        return ['hash' => $this->hash($path), 'plan' => $this->analyze($path, $account->portalGovernorateId())];
    }

    /**
     * @return int how many cases were added
     *
     * @throws ValidationException when the file changed since the preview, has an error, or another add of the governorate is running
     */
    public function import(User $account, string $path, string $expectedHash): int
    {
        $governorateId = $account->portalGovernorateId();

        return $this->lock->run($governorateId, 'file', function () use ($account, $governorateId, $path, $expectedHash): int {
            $hash = $this->hash($path);
            hash_equals($expectedHash, $hash) || throw $this->fileError(__('case_study_import.errors.hash_mismatch'));

            return DB::transaction(fn (): int => $this->write($account, $governorateId, $this->analyze($path, $governorateId), $hash));
        });
    }

    private function write(User $account, int $governorateId, CaseImportPlan $plan, string $hash): int
    {
        $plan->ok() || throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
        $accountId = (int) $account->getKey();

        $this->requests->insertAdded(array_map(fn (CaseImportPlanRow $planned): array => $this->attributes->row(
            $planned->person ?? throw $this->fileError(__('case_study_import.errors.not_valid_anymore')),
            $planned->row->person,
            $planned->row->study,
            $governorateId,
            $accountId,
            MemberRequestSource::Import,
        ), $plan->rows));

        $items = $this->reviews->rows($plan->rows);
        $this->dataReviews->insertOpen($items);
        $this->audit->event(AuditLogName::Intake, AuditEvent::Imported, null, [
            'governorate_id' => $governorateId, 'user_id' => $accountId, 'rows' => count($plan->rows),
            'reviews' => count($items), 'file_sha256' => $hash, 'source' => MemberRequestSource::Import->value,
        ]);

        return count($plan->rows);
    }

    private function analyze(string $path, int $governorateId): CaseImportPlan
    {
        try {
            return $this->analyzer->analyze($this->reader->read($path), $governorateId);
        } catch (CaseImportFileException $e) {
            return CaseImportPlan::fileFailed($e->getMessage());
        }
    }

    private function hash(string $path): string
    {
        return hash_file('sha256', $path) ?: throw $this->fileError(__('case_study_import.errors.unreadable'));
    }

    private function fileError(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
