<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\Permission;
use App\Exceptions\DeletedPersonExistsException;
use App\Models\CaseStudyImport;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\CaseStudySenderService;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Services\Import\CaseStudies\CaseImportAnalyzer;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\CaseStudies\CaseImportReader;
use App\Services\Import\CaseStudies\CaseImportResult;
use App\Services\Import\Diff\ImportDiffChoices;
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
        private readonly FilledFieldGuard $guard,
        private readonly ImportDiffChoices $choices,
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
     * @param  array<int|string, mixed>  $choices  Excel row number => choice for each row that differs from the registry (#264)
     *
     * @throws ValidationException when the file changed since the preview, was imported before, has an error, a differing row has no choice, or another import of the user is running
     */
    public function import(string $path, string $expectedHash, array $sender, array $choices = []): CaseImportResult
    {
        $lock = Cache::lock('case-study-import:user:'.auth()->id(), self::LOCK_SECONDS);
        $lock->get() || throw $this->fileError(__('case_study_import.errors.already_running'));

        try {
            return $this->run($path, $expectedHash, $sender, $choices);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $sender
     * @param  array<int|string, mixed>  $choices
     */
    private function run(string $path, string $expectedHash, array $sender, array $choices): CaseImportResult
    {
        $hash = $this->hash($path);
        hash_equals($expectedHash, $hash) || throw $this->fileError(__('case_study_import.errors.hash_mismatch'));

        return DB::transaction(function () use ($path, $hash, $sender, $choices): CaseImportResult {
            $before = $this->imports->findByHash($hash);
            $before === null || throw $this->fileError($this->alreadyImported($before));
            $plan = $this->analyze($path);
            $plan->ok() || throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
            $chosen = $this->choices->resolve($plan, $choices);
            $chosen->rows !== [] || throw $this->fileError(__('case_study_import.errors.all_skipped'));

            return $this->write($chosen, $hash, $sender, count($plan->rows) - count($chosen->rows));
        });
    }

    /** @param  array<string, mixed>  $sender */
    private function write(CaseImportPlan $plan, string $hash, array $sender, int $skipped): CaseImportResult
    {
        $people = $this->writePeople($plan);
        $moment = CarbonImmutable::now();
        $numbers = $this->numbers->nextBlock($moment, count($plan->rows));
        $import = $this->createImport($hash, count($plan->rows));
        $sender = $this->sender->resolve($sender);

        $this->imports->insertStudies($this->studyRows($plan, $people, $numbers, $import, $sender, $moment));
        foreach ($this->imports->studiesOfImport($import->id) as $study) {
            $this->studies->recordCreated($study);
        }
        $this->audit->event(AuditLogName::CaseStudy, AuditEvent::Imported, $import, $this->auditProperties($plan, $hash, $sender, $skipped));
        DataVersion::bumpAfterCommit();

        return new CaseImportResult($import->id, count($numbers), $numbers[0]->display(), $numbers[count($numbers) - 1]->display());
    }

    /**
     * One create or update (with its audit entry) per row: the file has at most 500 rows and the registry people are
     * locked in a single query first, so the lock time stays short and no read happens per row.
     *
     * @return list<Person> in the order of the plan rows
     */
    private function writePeople(CaseImportPlan $plan): array
    {
        $locked = $this->lockedPeople($plan);

        try {
            return array_map(fn (CaseImportPlanRow $row): Person => $this->person($row, $locked), $plan->rows);
        } catch (ValidationException $e) {
            throw $this->personRace($e);
        }
    }

    /**
     * The registry people of the file, read again with a row lock inside the write transaction: the analysis read
     * them without a lock, and someone may have filled a field since.
     *
     * @return array<string, Person> by national id
     */
    private function lockedPeople(CaseImportPlan $plan): array
    {
        $ids = [];
        foreach ($plan->rows as $planned) {
            $planned->person === null || $ids[] = (string) $planned->person->national_id;
        }

        $locked = [];
        foreach ($this->imports->personsByNationalIds($ids, lock: true) as $person) {
            $locked[(string) $person->national_id] = $person;
        }

        return $locked;
    }

    /** @param  array<string, Person>  $locked */
    private function person(CaseImportPlanRow $planned, array $locked): Person
    {
        if ($planned->person === null) {
            return $this->people->createFromEntry($planned->personFields, $planned->row->id);
        }

        $current = $locked[(string) $planned->person->national_id] ?? null;
        ($current === null || $current->trashed()) && throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
        $fields = $this->guard->compare($current, $planned->row->person)['blanks'];
        $planned->useFile && $fields += $this->guard->overwrites($current, $planned->row->person);

        return $fields === [] ? $current : $this->people->update($current, $fields);
    }

    /** A person added or changed by someone else since the check shows as a file error, not on a field the page does not have. */
    private function personRace(ValidationException $e): ValidationException
    {
        $race = $e instanceof DeletedPersonExistsException || array_key_exists('national_id', $e->errors());

        return $this->fileError(__($race ? 'case_study_import.errors.person_race' : 'case_study_import.errors.not_valid_anymore'));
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
    private function auditProperties(CaseImportPlan $plan, string $hash, array $sender, int $skipped): array
    {
        return [
            'rows' => count($plan->rows),
            'new_people' => $plan->summary()['new_people'],
            'skipped_rows' => $skipped,
            'overwritten_people' => $plan->overwrites(),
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

        return $this->analyzer->analyze($sheet, (bool) auth()->user()?->can(Permission::PersonsCreate->value), (bool) auth()->user()?->can(Permission::PersonsUpdate->value));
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
