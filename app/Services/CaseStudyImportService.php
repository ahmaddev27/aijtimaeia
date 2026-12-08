<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\Permission;
use App\Models\CaseStudyImport;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\CaseStudySenderService;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Services\Import\CaseStudies\CaseImportAnalyzer;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\CaseStudies\CaseImportReader;
use App\Services\Import\CaseStudies\CaseImportResult;
use App\Support\ArabicDate;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use App\Support\OutgoingNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Excel import of case studies (issue #253). The file is read from the path of the upload and never stored.
 * `preview()` only reads and checks. `import()` reads and checks the same file again, and writes everything in one
 * transaction or nothing: one outgoing-number block, one import row, the people, the studies and their audit entries.
 */
class CaseStudyImportService
{
    private const LOCK_SECONDS = 120;

    public function __construct(
        private readonly CaseImportReader $reader,
        private readonly CaseImportAnalyzer $analyzer,
        private readonly CaseStudyImportRepository $imports,
        private readonly PersonService $people,
        private readonly CaseStudyService $studies,
        private readonly PersonSnapshotBuilder $snapshots,
        private readonly CaseStudySenderService $sender,
        private readonly OutgoingNumberService $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Reads and checks the file without writing anything.
     *
     * @return array{hash: string, plan: CaseImportPlan} the SHA-256 of the file is what the confirm request must send back
     */
    public function preview(string $path): array
    {
        $hash = $this->hash($path);
        $before = $this->imports->findByHash($hash);

        return ['hash' => $hash, 'plan' => $before === null ? $this->analyze($path) : CaseImportPlan::fileFailed($this->alreadyImported($before))];
    }

    /**
     * @param  array<string, mixed>  $sender  sender_type, sender_committee_id and sender_name as validated
     *
     * @throws ValidationException when the file changed since the preview, was imported before, has an error, or another import of the user is running
     */
    public function import(string $path, string $expectedHash, array $sender): CaseImportResult
    {
        $lock = Cache::lock('case-study-import:user:'.auth()->id(), self::LOCK_SECONDS);
        $lock->get() || throw $this->fileError(__('case_study_import.errors.already_running'));

        try {
            return $this->run($path, $expectedHash, $sender);
        } finally {
            $lock->release();
        }
    }

    /** @param  array<string, mixed>  $sender */
    private function run(string $path, string $expectedHash, array $sender): CaseImportResult
    {
        $hash = $this->hash($path);
        hash_equals($expectedHash, $hash) || throw $this->fileError(__('case_study_import.errors.hash_mismatch'));

        return DB::transaction(function () use ($path, $hash, $sender): CaseImportResult {
            $before = $this->imports->findByHash($hash);
            $before === null || throw $this->fileError($this->alreadyImported($before));
            $plan = $this->analyze($path);
            $plan->ok() || throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));

            return $this->write($plan, $hash, $sender);
        });
    }

    /** @param  array<string, mixed>  $sender */
    private function write(CaseImportPlan $plan, string $hash, array $sender): CaseImportResult
    {
        $people = array_map(fn (CaseImportPlanRow $row): Person => $this->person($row), $plan->rows);
        $moment = CarbonImmutable::now();
        $numbers = $this->numbers->nextBlock($moment, count($plan->rows));
        $import = $this->createImport($hash, count($plan->rows));
        $sender = $this->sender->resolve($sender);

        $this->imports->insertStudies($this->studyRows($plan, $people, $numbers, $import, $sender, $moment));
        foreach ($this->imports->studiesOfImport($import->id) as $study) {
            $this->studies->recordCreated($study);
        }
        $this->audit->event(AuditLogName::CaseStudy, AuditEvent::Imported, $import, $this->auditProperties($plan, $hash, $sender));
        DataVersion::bumpAfterCommit();

        return new CaseImportResult($import->id, count($numbers), $numbers[0]->display(), $numbers[count($numbers) - 1]->display());
    }

    private function person(CaseImportPlanRow $planned): Person
    {
        if ($planned->person === null) {
            return $this->people->createFromEntry($planned->personFields, $planned->row->id);
        }

        return $planned->personFields === [] ? $planned->person : $this->people->update($planned->person, $planned->personFields);
    }

    private function createImport(string $hash, int $rows): CaseStudyImport
    {
        try {
            return $this->imports->create(auth()->id(), $hash, $rows);
        } catch (UniqueConstraintViolationException) {
            throw $this->fileError(__('case_study_import.errors.already_imported_now'));
        }
    }

    /**
     * @param  list<Person>  $people  in the order of the plan rows
     * @param  list<OutgoingNumber>  $numbers
     * @param  array<string, mixed>  $sender  the resolved sender columns
     * @return list<array<string, mixed>>
     */
    private function studyRows(CaseImportPlan $plan, array $people, array $numbers, CaseStudyImport $import, array $sender, CarbonImmutable $moment): array
    {
        $rows = [];

        foreach ($plan->rows as $index => $planned) {
            $person = $people[$index];
            $rows[] = [
                ...$planned->row->study,
                ...$sender,
                'person_id' => $person->getKey(),
                'outgoing_number' => $numbers[$index]->number,
                'outgoing_year' => $numbers[$index]->year,
                'letter_date' => BusinessTime::fromUtc($moment)->toDateString(),
                'person_snapshot' => $this->snapshots->build($person, $planned->row->study['task_title'] ?? null),
                'governorate_id' => $person->governorate_id,
                'status' => CaseStudyStatus::Pending->value,
                'created_by' => auth()->id(),
                'import_id' => $import->id,
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $sender  the resolved sender columns
     * @return array<string, mixed> counts, the file hash and the printed sender name: no person data
     */
    private function auditProperties(CaseImportPlan $plan, string $hash, array $sender): array
    {
        return [
            'rows' => count($plan->rows),
            'new_people' => $plan->summary()['new_people'],
            'file_sha256' => $hash,
            'sender_name' => $sender['sender_name'] ?? null,
        ];
    }

    private function analyze(string $path): CaseImportPlan
    {
        try {
            $sheet = $this->reader->read($path);
        } catch (CaseImportFileException $e) {
            return CaseImportPlan::fileFailed($e->getMessage());
        }

        return $this->analyzer->analyze($sheet, (bool) auth()->user()?->can(Permission::PersonsCreate->value));
    }

    private function hash(string $path): string
    {
        return hash_file('sha256', $path) ?: throw $this->fileError(__('case_study_import.errors.unreadable'));
    }

    private function alreadyImported(CaseStudyImport $before): string
    {
        return (string) __('case_study_import.errors.already_imported', ['date' => ArabicDate::date(BusinessTime::fromUtc($before->created_at))]);
    }

    private function fileError(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
