<?php

namespace App\Services\Governorate\Cases;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MemberRequestSource;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\CaseStudies\CaseImportReader;
use App\Services\Import\Diff\ImportDiffChoices;
use App\Services\PersonService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Excel import of a governorate's own cases (#263). The file is read from the path of the upload and never stored.
 * `preview()` only reads and checks. `import()` reads and checks the same file again and writes every row, accepted at
 * once, in one transaction, or nothing. A row that differs from the registry needs the user's choice (#264): the
 * registry's data (a difference in the name, phone or gender then opens a review item), the file's data (the person is
 * updated, audited), or a skip.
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
        private readonly CaseStudyImportRepository $imports,
        private readonly PersonService $people,
        private readonly FilledFieldGuard $guard,
    ) {}

    /**
     * @return array{hash: string, plan: CaseImportPlan} the SHA-256 of the file is what the confirm request must send back
     */
    public function preview(User $account, string $path): array
    {
        return ['hash' => $this->hash($path), 'plan' => $this->analyze($path, $account->portalGovernorateId())];
    }

    /**
     * @param  array<int|string, mixed>  $choices  Excel row number => choice for each row that differs from the registry
     * @return int how many cases were added
     *
     * @throws ValidationException when the file changed since the preview, has an error, a differing row has no choice, or another add of the governorate is running
     */
    public function import(User $account, string $path, string $expectedHash, array $choices = []): int
    {
        $governorateId = $account->portalGovernorateId();

        return $this->lock->run($governorateId, 'file', function () use ($account, $governorateId, $path, $expectedHash, $choices): int {
            $hash = $this->hash($path);
            hash_equals($expectedHash, $hash) || throw $this->fileError(__('case_study_import.errors.hash_mismatch'));

            return DB::transaction(fn (): int => $this->write($account, $governorateId, $this->analyze($path, $governorateId), $hash, $choices));
        });
    }

    /** @param  array<int|string, mixed>  $choices */
    private function write(User $account, int $governorateId, CaseImportPlan $checked, string $hash, array $choices): int
    {
        $checked->ok() || throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
        $plan = $this->choices->resolve($checked, $choices);
        $plan->rows !== [] || throw $this->fileError(__('case_study_import.errors.all_skipped'));
        $accountId = (int) $account->getKey();
        $locked = $this->lockedPeople($plan);

        $this->requests->insertAdded(array_map(fn (CaseImportPlanRow $planned): array => $this->attributes->row(
            $this->person($planned, $governorateId, $locked),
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
            'skipped_rows' => count($checked->rows) - count($plan->rows), 'overwritten_people' => $plan->overwrites(),
        ]);

        return count($plan->rows);
    }

    /**
     * The people who take the file's values, locked in one query ordered by id: the same lock order as the committee's
     * import, so two imports touching the same people cannot wait on each other in a cycle.
     *
     * @return array<string, Person> by national id
     */
    private function lockedPeople(CaseImportPlan $plan): array
    {
        $ids = [];
        foreach ($plan->rows as $planned) {
            $planned->useFile && $planned->person !== null && $ids[] = (string) $planned->person->national_id;
        }

        $locked = [];
        foreach ($this->imports->personsByNationalIds($ids, lock: true) as $person) {
            $locked[(string) $person->national_id] = $person;
        }

        return $locked;
    }

    /**
     * The person of a row: the registry's as it is, or, when the user chose the file's data, re-read under a row lock
     * and updated (one audit entry per change; the data version moves after the commit).
     *
     * @param  array<string, Person>  $locked  by national id
     */
    private function person(CaseImportPlanRow $planned, int $governorateId, array $locked): Person
    {
        $person = $planned->person ?? throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
        if (! $planned->useFile) {
            return $person;
        }

        $current = $locked[(string) $person->national_id] ?? null;
        ($current === null || $current->trashed() || (int) $current->governorate_id !== $governorateId) && throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
        $fields = $this->guard->overwrites($current, $planned->row->person);

        try {
            return $fields === [] ? $current : $this->people->update($current, $fields);
        } catch (ValidationException) {
            throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
        }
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
