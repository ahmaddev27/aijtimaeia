<?php

namespace App\Services\Governorate\Cases;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MemberRequestSource;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\CaseStudies\CaseImportReader;
use App\Services\Import\CaseStudies\ImportCorrections;
use App\Services\Import\CaseStudies\ImportExclusions;
use App\Services\Import\Diff\ImportDiffChoices;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Excel import of a governorate's own cases (#263). The file is read from the path of the upload and never stored.
 * `preview()` only reads and checks. `import()` reads and checks the same file again and writes every row, accepted at
 * once, in one transaction, or nothing. A row that differs from the registry needs the user's choice (#264): the
 * registry's data (a difference in the name, phone or gender then opens a review item) or a skip. The portal never
 * changes the registry: the file's data is not offered.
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
        private readonly ImportDiffChoices $choices,
    ) {}

    /**
     * @return array{hash: string, plan: CaseImportPlan} the SHA-256 of the file is what the confirm request must send back
     */
    public function preview(User $account, string $path, ImportCorrections $corrections, ImportExclusions $exclusions): array
    {
        return ['hash' => $this->hash($path), 'plan' => $this->analyze($path, $account->portalGovernorateId(), $corrections, $exclusions)];
    }

    /**
     * @param  array<int|string, mixed>  $choices  Excel row number => choice for each row that differs from the registry
     * @return array{count: int, excluded: list<int>} how many cases were added, and the rows the user left out
     *
     * @throws ValidationException when the file changed since the preview, has an error, a differing row has no choice, or another add of the governorate is running
     */
    public function import(User $account, string $path, string $expectedHash, array $choices, ImportCorrections $corrections, ImportExclusions $exclusions): array
    {
        $governorateId = $account->portalGovernorateId();

        return $this->lock->run($governorateId, 'file', function () use ($account, $governorateId, $path, $expectedHash, $choices, $corrections, $exclusions): array {
            $hash = $this->hash($path);
            hash_equals($expectedHash, $hash) || throw $this->fileError(__('case_study_import.errors.hash_mismatch'));

            return DB::transaction(fn (): array => $this->write($account, $governorateId, $this->analyze($path, $governorateId, $corrections, $exclusions), $hash, $choices, $corrections, $exclusions));
        });
    }

    /**
     * @param  array<int|string, mixed>  $choices
     * @return array{count: int, excluded: list<int>}
     */
    private function write(User $account, int $governorateId, CaseImportPlan $checked, string $hash, array $choices, ImportCorrections $corrections, ImportExclusions $exclusions): array
    {
        $checked->ok() || throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
        $plan = $this->choices->resolve($checked, $choices);
        $plan->rows !== [] || throw $this->fileError(__('case_study_import.errors.all_skipped'));
        $accountId = (int) $account->getKey();

        $this->requests->insertAdded(array_map(fn (CaseImportPlanRow $planned): array => $this->attributes->row(
            $this->person($planned),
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
            'skipped_rows' => count($checked->rows) - count($plan->rows),
            'corrected_cells' => $corrections->cellCount(), 'corrected_rows' => $corrections->rowCount(),
            'excluded_rows' => $exclusions->count(), 'excluded_row_numbers' => $exclusions->rows,
        ]);

        return ['count' => count($plan->rows), 'excluded' => $exclusions->rows];
    }

    private function person(CaseImportPlanRow $planned): Person
    {
        return $planned->person ?? throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
    }

    private function analyze(string $path, int $governorateId, ImportCorrections $corrections, ImportExclusions $exclusions): CaseImportPlan
    {
        try {
            $sheet = $exclusions->apply($corrections->apply($this->reader->read($path), GovernorateCaseColumns::KEYS));

            return $this->analyzer->analyze($sheet, $governorateId);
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
