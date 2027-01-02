<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\IdStatus;
use App\Enums\Permission;
use App\Enums\PersonSource;
use App\Exceptions\DeletedPersonExistsException;
use App\Models\CaseStudy;
use App\Models\CaseStudyImport;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Budgets\BudgetLineRef;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Services\Import\CaseStudies\CaseImportAnalyzer;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportMode;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\CaseStudies\CaseImportReader;
use App\Services\Import\CaseStudies\CaseImportResult;
use App\Services\Import\CaseStudies\ImportCorrections;
use App\Services\Import\CaseStudies\ImportExclusions;
use App\Services\Import\Diff\ImportDiffChoices;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use App\Support\OutgoingNumber;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The Excel import of case studies (issue #253). The file is read from the path of the upload and never stored.
 * `preview()` only reads and checks. `import()` reads and checks the same file again, and writes everything in one
 * transaction or nothing: one outgoing-number block, one import row, the people, the studies and their audit entries.
 */
class CaseStudyImportService
{
    private const LOCK_SECONDS = 120;

    /** The audit entry names at most this many senders; the count says how many there were. */
    private const AUDIT_SENDERS = 5;

    /** The columns a disbursement fills; a pending study has none of them. */
    private const DISBURSEMENT_COLUMNS = ['amount', 'currency', 'budget_fund_id', 'budget_governorate_id', 'disbursed_at', 'disbursed_by'];

    public function __construct(
        private readonly CaseImportReader $reader,
        private readonly CaseImportAnalyzer $analyzer,
        private readonly CaseStudyImportRepository $imports,
        private readonly PersonService $people,
        private readonly CaseStudyService $studies,
        private readonly PersonSnapshotBuilder $snapshots,
        private readonly OutgoingNumberService $numbers,
        private readonly AuditLogger $audit,
        private readonly FilledFieldGuard $guard,
        private readonly ImportDiffChoices $choices,
    ) {}

    /**
     * Reads and checks the file without writing anything.
     *
     * @return array{hash: string, token: string, plan: CaseImportPlan} the SHA-256 of the file and the token of the file with the chosen mode, the corrections and the excluded rows are what the confirm request must send back
     */
    public function preview(string $path, CaseImportMode $mode, ImportCorrections $corrections, ImportExclusions $exclusions): array
    {
        $hash = $this->hash($path);

        return [
            'hash' => $hash,
            'token' => $mode->token($hash, $corrections, $exclusions),
            'plan' => $this->analyze($path, $mode, $corrections, $exclusions),
        ];
    }

    /**
     * @param  array<int|string, mixed>  $choices  Excel row number => choice for each row that differs from the registry (#264)
     *
     * @throws ValidationException when the file or the chosen type and date changed since the preview, the file has an error, a differing row has no choice, or another import of the user is running
     */
    public function import(string $path, string $expectedHash, array $choices, CaseImportMode $mode, string $token, ImportCorrections $corrections, ImportExclusions $exclusions): CaseImportResult
    {
        $lock = Cache::lock('case-study-import:user:'.auth()->id(), self::LOCK_SECONDS);
        $lock->get() || throw $this->fileError(__('case_study_import.errors.already_running'));

        try {
            return $this->run($path, $expectedHash, $choices, $mode, $token, $corrections, $exclusions);
        } finally {
            $lock->release();
        }
    }

    /** @param  array<int|string, mixed>  $choices */
    private function run(string $path, string $expectedHash, array $choices, CaseImportMode $mode, string $token, ImportCorrections $corrections, ImportExclusions $exclusions): CaseImportResult
    {
        $hash = $this->hash($path);
        hash_equals($expectedHash, $hash) || throw $this->fileError(__('case_study_import.errors.hash_mismatch'));
        hash_equals($mode->token($hash, $corrections, $exclusions), $token) || throw $this->fileError(__('case_study_import.errors.mode_mismatch'));

        return DB::transaction(function () use ($path, $hash, $choices, $mode, $corrections, $exclusions): CaseImportResult {
            $plan = $this->analyze($path, $mode, $corrections, $exclusions);
            $plan->ok() || throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
            $chosen = $this->choices->resolve($plan, $choices);
            $chosen->rows !== [] || throw $this->fileError(__('case_study_import.errors.all_skipped'));

            return $this->write($chosen, $hash, count($plan->rows) - count($chosen->rows), $mode, $corrections, $exclusions);
        });
    }

    private function write(CaseImportPlan $plan, string $hash, int $skipped, CaseImportMode $mode, ImportCorrections $corrections, ImportExclusions $exclusions): CaseImportResult
    {
        $people = $this->writePeople($plan);
        $moment = CarbonImmutable::now();
        // The numbers come first: their row lock puts imports in a queue, so the next check sees what the one before saved.
        $numbers = $this->numbers->nextBlock($moment, count($plan->rows));
        $this->refuseSameMonth($people, $mode);
        $import = $this->createImport($hash, count($plan->rows));

        $this->imports->insertStudies($this->studyRows($plan, $people, $numbers, $import, $moment, $mode));
        $this->recordStudies($this->imports->studiesOfImport($import->id), $mode);
        $this->audit->event(AuditLogName::CaseStudy, AuditEvent::Imported, $import, $this->auditProperties($plan, $hash, $skipped, $mode, $corrections, $exclusions));
        DataVersion::bumpAfterCommit();

        return new CaseImportResult($import->id, count($numbers), $numbers[0]->display(), $numbers[count($numbers) - 1]->display(), $exclusions->rows);
    }

    /**
     * Asked again once the numbers are taken: another import may have saved the same names since the check.
     *
     * @param  list<Person>  $people
     */
    private function refuseSameMonth(array $people, CaseImportMode $mode): void
    {
        $ids = array_map(fn (Person $person): int => (int) $person->getKey(), $people);
        $this->imports->personsWithStudyIn($ids, $mode->month(), lock: true) === [] || throw $this->fileError(__('case_study_import.errors.same_month_race'));
    }

    /**
     * The created entry of every study in one insert, and for disbursed studies the status entry a disbursement writes.
     *
     * @param  Collection<int, CaseStudy>  $studies
     */
    private function recordStudies(Collection $studies, CaseImportMode $mode): void
    {
        $this->studies->recordCreatedMany($mode->disbursed() ? $studies->map(fn (CaseStudy $study): CaseStudy => $this->asCreated($study)) : $studies);
        $mode->disbursed() && $this->audit->statusTransitionMany(AuditLogName::CaseStudy, $studies->map(fn (CaseStudy $study): array => [
            $study,
            CaseStudyStatus::Pending->value,
            CaseStudyStatus::Disbursed->value,
            DisbursementService::pendingState(),
            Arr::only(DisbursementService::pendingState(), DisbursementService::MONEY_FIELDS),
            Arr::only($study->getAttributes(), DisbursementService::MONEY_FIELDS),
        ])->all());
    }

    /** The study as it was created, before the disbursement: the history then reads like a normal disbursement. */
    private function asCreated(CaseStudy $study): CaseStudy
    {
        return (clone $study)->forceFill(['status' => CaseStudyStatus::Pending->value, ...array_fill_keys(self::DISBURSEMENT_COLUMNS, null)]);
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
     * @return array<int, Person> by person id
     */
    private function lockedPeople(CaseImportPlan $plan): array
    {
        $ids = [];
        foreach ($plan->rows as $planned) {
            $planned->person === null || $ids[] = (int) $planned->person->id;
        }

        $locked = [];
        foreach ($this->imports->lockPersons($ids) as $person) {
            $locked[(int) $person->id] = $person;
        }

        return $locked;
    }

    /** @param  array<int, Person>  $locked */
    private function person(CaseImportPlanRow $planned, array $locked): Person
    {
        if ($planned->person === null) {
            return $this->people->createFromEntry($planned->personFields, $planned->row->id, [...$this->confirmedId($planned), 'source' => PersonSource::Social->value]);
        }

        $current = $locked[(int) $planned->person->id] ?? null;
        ($current === null || $current->trashed() || ! $this->sameId($current, $planned->person)) && throw $this->fileError(__('case_study_import.errors.not_valid_anymore'));
        $fields = $this->guard->compare($current, $planned->row->person)['blanks'];
        $planned->useFile && $fields += $this->guard->overwrites($current, $planned->row->person);
        $fields = $planned->withoutPlaceWhenStudyOnly($fields);

        return $fields === [] ? $current : $this->people->update($current, $fields);
    }

    /** The row was matched by the person's id, so an id changed since the check no longer belongs to the row. */
    private function sameId(Person $current, Person $checked): bool
    {
        return $current->national_id === $checked->national_id && $current->national_id_raw === $checked->national_id_raw;
    }

    /**
     * An id the user confirmed is stored as the national id too, with its status: the next file then finds the person
     * by it instead of adding a second one.
     *
     * @return array{national_id?: string}
     */
    private function confirmedId(CaseImportPlanRow $planned): array
    {
        $id = $planned->row->id;

        return $id->status === IdStatus::InvalidChecksum && $id->normalized !== null ? ['national_id' => $id->normalized] : [];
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
            return $this->imports->create(auth()->id(), $this->fingerprint($hash), $rows);
        } catch (UniqueConstraintViolationException) {
            throw $this->fileError(__('case_study_import.errors.already_imported_now'));
        }
    }

    /**
     * @param  list<Person>  $people  in the order of the plan rows
     * @param  list<OutgoingNumber>  $numbers
     * @return list<array<string, mixed>>
     */
    private function studyRows(CaseImportPlan $plan, array $people, array $numbers, CaseStudyImport $import, CarbonImmutable $moment, CaseImportMode $mode): array
    {
        $rows = [];
        $disbursedAt = $mode->disbursed() ? $mode->disbursedAt() : null;

        foreach ($plan->rows as $index => $planned) {
            $person = $people[$index];
            $studyGovernorate = $planned->studyGovernorateId() ?? (int) $person->governorate_id;
            $rows[] = [
                ...($planned->row->sender ?? throw $this->fileError(__('case_study_import.errors.not_valid_anymore'))),
                ...$this->statusColumns($planned->row->study, $studyGovernorate, $disbursedAt),
                'person_id' => $person->getKey(),
                'outgoing_number' => $numbers[$index]->number,
                'outgoing_year' => $numbers[$index]->year,
                'letter_date' => BusinessTime::fromUtc($moment)->toDateString(),
                'person_snapshot' => $this->snapshots->build($person, null, [], $planned->studyGovernorateId()),
                'governorate_id' => $planned->studyGovernorateId() ?? $person->governorate_id,
                'created_by' => auth()->id(),
                'import_id' => $import->id,
            ];
        }

        return $rows;
    }

    /**
     * The status and the money of a study: nothing for a pending one, and for a disbursed one what a disbursement
     * writes. A budget line that names the study's own governorate is stored as the empty line, as the form does.
     *
     * @param  array<string, mixed>  $study  the row's amount, currency and budget line
     * @param  CarbonImmutable|null  $disbursedAt  the one payment moment of the whole file; null for a file of pending studies
     * @return array<string, mixed>
     */
    private function statusColumns(array $study, int $studyGovernorate, ?CarbonImmutable $disbursedAt): array
    {
        if ($disbursedAt === null) {
            return ['status' => CaseStudyStatus::Pending->value, ...array_fill_keys(self::DISBURSEMENT_COLUMNS, null)];
        }

        $chosen = $study['budget_governorate_id'] === null ? null : (int) $study['budget_governorate_id'];

        return [
            'status' => CaseStudyStatus::Disbursed->value,
            'updated_by' => auth()->id(),
            ...DisbursementService::disbursedFields(
                (int) auth()->id(), (string) $study['amount'], (string) $study['currency'], $study['budget_fund_id'],
                BudgetLineRef::chosen($chosen, $studyGovernorate), $disbursedAt,
            ),
        ];
    }

    /**
     * @return array<string, mixed> counts, the file hash and the sender names (committee or party names): no person data
     */
    private function auditProperties(CaseImportPlan $plan, string $hash, int $skipped, CaseImportMode $mode, ImportCorrections $corrections, ImportExclusions $exclusions): array
    {
        $names = array_values(array_unique(array_map(fn (CaseImportPlanRow $planned): string => (string) ($planned->row->sender['sender_name'] ?? ''), $plan->rows)));

        return [
            'rows' => count($plan->rows),
            'new_people' => $plan->summary()['new_people'],
            'type' => $mode->type->value,
            'disbursed_on' => $mode->disbursed() ? $mode->disbursedOn : null,
            'skipped_rows' => $skipped,
            'corrected_cells' => $corrections->cellCount(),
            'corrected_rows' => $corrections->rowCount(),
            'excluded_rows' => $exclusions->count(),
            'excluded_row_numbers' => $exclusions->rows,
            'overwritten_people' => $plan->overwrites(),
            'study_governorate_from_file' => $plan->studyGovernorateOverrides(),
            'file_sha256' => $hash,
            'senders_count' => count($names),
            'sender_names' => implode('، ', array_slice($names, 0, self::AUDIT_SENDERS)).(count($names) > self::AUDIT_SENDERS ? '…' : ''),
        ];
    }

    private function analyze(string $path, CaseImportMode $mode, ImportCorrections $corrections, ImportExclusions $exclusions): CaseImportPlan
    {
        try {
            $sheet = $exclusions->apply($corrections->apply($this->reader->read($path)));
        } catch (CaseImportFileException $e) {
            return CaseImportPlan::fileFailed($e->getMessage());
        }

        return $this->analyzer->analyze($sheet, $mode, (bool) auth()->user()?->can(Permission::PersonsCreate->value), (bool) auth()->user()?->can(Permission::PersonsUpdate->value), $corrections);
    }

    private function hash(string $path): string
    {
        return hash_file('sha256', $path) ?: throw $this->fileError(__('case_study_import.errors.unreadable'));
    }

    /**
     * The same file may come back, for another month or after its studies were deleted (owner request 2026-12-28), and
     * the column is unique: a repeat is stored under a fingerprint of its own. The audit entry keeps the real one.
     */
    private function fingerprint(string $hash): string
    {
        return $this->imports->findByHash($hash) === null ? $hash : hash('sha256', $hash.'|'.Str::uuid()->toString());
    }

    private function fileError(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}
