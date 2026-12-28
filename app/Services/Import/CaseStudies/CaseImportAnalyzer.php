<?php

namespace App\Services\Import\CaseStudies;

use App\Enums\IdStatus;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Budgets\BudgetMonth;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\Import\Diff\ImportDiffDescriber;
use App\Services\Import\Diff\ImportDiffRow;

/**
 * Checks every row of the file against the registry (issue #253) and decides what each row does to its person.
 * The people and their study counts are read once for the whole file; the checks of a row never query.
 */
class CaseImportAnalyzer
{
    private const COLUMN_OF_FIELD = ['governorate_id' => 'governorate', 'sector_id' => 'sector', 'region_id' => 'region'];

    public function __construct(
        private readonly CaseImportTemplateRowParser $parser,
        private readonly CaseStudyImportRepository $repository,
        private readonly FilledFieldGuard $guard,
        private readonly CaseImportLookups $lookups,
        private readonly ImportDiffDescriber $differences,
    ) {}

    public function analyze(CaseImportSheet $sheet, CaseImportMode $mode, bool $canCreatePeople, bool $canUpdatePeople = false, ImportCorrections $corrections = new ImportCorrections): CaseImportPlan
    {
        $columns = CaseImportColumns::resolve($sheet->header, null, CaseImportColumns::requiredFor($mode));
        if ($columns['errors'] !== []) {
            return CaseImportPlan::fileFailed(...$columns['errors']);
        }

        $cells = $sheet->keyed($columns['map']);
        $rows = $this->parseRows($cells, $mode);
        [$people, $counts, $inMonth, $shared] = $this->registry($rows, $mode->month());
        $errors = [];
        $warnings = [];
        $planned = [];
        $seen = [];

        foreach ($rows as $row) {
            $key = $row->id->normalized ?? $row->id->raw;
            $rowErrors = [...$row->issues, ...$this->duplicate($row, $key, $seen)];
            $person = $row->id->normalized === null ? null : ($people[$row->id->normalized] ?? null);
            $plan = $person === null ? $this->newPerson($row, $canCreatePeople, $corrections) : $this->knownPerson($row, $person, $counts, $canUpdatePeople);
            $rowErrors = [...$rowErrors, ...$this->sharedId($row, $shared), ...$this->sameMonth($row, $person, $inMonth, $mode->month())];

            $errors = [...$errors, ...$rowErrors, ...$plan['errors']];
            $warnings = [...$warnings, ...$plan['warnings']];
            $plan['planned'] === null || $planned[] = $plan['planned'];
            $key === null || $seen[$key] ??= $row->number;
        }

        return new CaseImportPlan([], CaseImportIssue::annotate($errors, $cells), $warnings, $planned);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cells  Excel row number => column key => cell
     * @return list<CaseImportRow>
     */
    private function parseRows(array $cells, CaseImportMode $mode): array
    {
        $parsed = [];

        foreach ($cells as $number => $byKey) {
            $parsed[] = $this->parser->parse($number, $byKey, $mode);
        }

        return $parsed;
    }

    /**
     * @param  list<CaseImportRow>  $rows
     * @return array{0: array<string, Person>, 1: array<int, array{pending: int, previous: int}>, 2: array<int, int>, 3: list<string>} the third holds, as keys, the people who already have a study in the month; the fourth the ids several people share
     */
    private function registry(array $rows, BudgetMonth $month): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (CaseImportRow $row): ?string => $row->id->normalized, $rows))));
        $people = [];
        foreach ($this->repository->personsByNationalIds($ids) as $person) {
            $people[(string) $person->national_id] = $person;
        }
        [$unchecked, $shared] = $this->uncheckedPeople($rows, $people);
        $people += $unchecked;

        $personIds = array_values(array_map(fn (Person $person): int => (int) $person->id, $people));

        return [$people, $this->repository->studyCountsByPerson($personIds), array_flip($this->repository->personsWithStudyIn($personIds, $month)), $shared];
    }

    /**
     * A person added by hand with a wrong check digit has the id only as it was typed: they are found by it too, or the
     * file would add them a second time.
     *
     * @param  list<CaseImportRow>  $rows
     * @param  array<string, Person>  $people  those already found by their national id
     * @return array{0: array<string, Person>, 1: list<string>} the people by id, and the ids that several people share
     */
    private function uncheckedPeople(array $rows, array $people): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $id = $row->id->normalized;
            $row->id->status !== IdStatus::InvalidChecksum || $id === null || isset($people[$id]) || $ids[] = $id;
        }

        $found = [];
        $shared = [];
        foreach ($this->repository->personsByUncheckedIds(array_values(array_unique($ids)))->groupBy('national_id_raw') as $id => $same) {
            $live = $same->reject(fn (Person $person): bool => $person->trashed());
            if ($live->count() > 1) {
                $shared[] = (string) $id;

                continue;
            }

            $found[(string) $id] = $live->first() ?? $same->firstOrFail();
        }

        return [$found, $shared];
    }

    /**
     * @param  list<string>  $shared
     * @return list<CaseImportIssue>
     */
    private function sharedId(CaseImportRow $row, array $shared): array
    {
        return in_array($row->id->normalized, $shared, true)
            ? [new CaseImportIssue($row->number, null, (string) __('case_study_import.errors.shared_id'))]
            : [];
    }

    /**
     * @param  array<string, int>  $seen  id key => first row that used it
     * @return list<CaseImportIssue>
     */
    private function duplicate(CaseImportRow $row, ?string $key, array $seen): array
    {
        return $key !== null && isset($seen[$key])
            ? [CaseImportIssue::forColumn($row->number, 'national_id', (string) __('case_study_import.errors.duplicate_id', ['row' => $seen[$key]]))]
            : [];
    }

    /**
     * Nobody gets a second study in one month through a file (owner request 2026-12-28), whichever file the first one
     * came from. It is an error of the whole row: the way out is to leave the row out.
     *
     * @param  array<int, int>  $inMonth  person id => index
     * @return list<CaseImportIssue>
     */
    private function sameMonth(CaseImportRow $row, ?Person $person, array $inMonth, BudgetMonth $month): array
    {
        return $person !== null && isset($inMonth[(int) $person->id])
            ? [new CaseImportIssue($row->number, null, (string) __('case_study_import.errors.same_month', ['month' => $month->name().' '.$month->year]))]
            : [];
    }

    /** @return array{errors: list<CaseImportIssue>, warnings: list<CaseImportIssue>, planned: CaseImportPlanRow|null} */
    private function newPerson(CaseImportRow $row, bool $canCreate, ImportCorrections $corrections): array
    {
        if (! $canCreate) {
            // Without the permission the row can only be skipped, so it never blocks the save (#264).
            return ['errors' => [], 'warnings' => [], 'planned' => new CaseImportPlanRow($row, null, [], $this->differences->missing($row, false))];
        }

        $errors = [];
        foreach (['full_name', 'gender', 'marital_status'] as $key) {
            isset($row->person[$key]) || $this->hasIssue($row, $key) || $errors[] = CaseImportIssue::forColumn($row->number, $key, (string) __('case_study_import.errors.required_new_person'));
        }
        $errors = [...$errors, ...$this->hierarchy($row, $row->person), ...$this->newPersonIdErrors($row, $corrections)];
        $warnings = [new CaseImportIssue($row->number, null, (string) __('case_study_import.warnings.new_person')), ...$this->idWarnings($row)];

        return ['errors' => $errors, 'warnings' => $warnings, 'planned' => new CaseImportPlanRow($row, null, $this->guard->submitted($row->person), $this->differences->missing($row, $canCreate))];
    }

    /**
     * @param  array<int, array{pending: int, previous: int}>  $counts
     * @return array{errors: list<CaseImportIssue>, warnings: list<CaseImportIssue>, planned: CaseImportPlanRow|null}
     */
    private function knownPerson(CaseImportRow $row, Person $person, array $counts, bool $canUpdate): array
    {
        if ($person->trashed()) {
            return ['errors' => [new CaseImportIssue($row->number, null, (string) __('case_study_import.errors.person_deleted'))], 'warnings' => [], 'planned' => null];
        }

        $compared = $this->guard->compare($person, $row->person);
        $errors = [...$this->missingForPerson($row, $person), ...$this->hierarchy($row, $this->effective($person, $compared['blanks']))];
        $warnings = $this->history($row, $counts[$person->id] ?? null);

        $diff = $this->difference($row, $person, $compared, $canUpdate);
        $fileGovernorate = $diff?->studyGovernorateOnly ? $this->id($row->person, 'governorate_id') : null;

        return ['errors' => $errors, 'warnings' => $warnings, 'planned' => new CaseImportPlanRow($row, $person, $compared['blanks'], $diff, $fileGovernorate)];
    }

    /**
     * @param  array{blanks: array<string, mixed>, differing: list<string>}  $compared
     */
    private function difference(CaseImportRow $row, Person $person, array $compared, bool $canUpdate): ?ImportDiffRow
    {
        if ($compared['differing'] === []) {
            return null;
        }

        $studyOnly = $canUpdate && $this->studyGovernorateOnly($row, $person, $compared);

        return $this->differences->differing($row, $person, $compared['differing'], $studyOnly || ($canUpdate && $this->fileKeepsHierarchy($row, $person, $compared)), $studyOnly);
    }

    /**
     * The governorate of the file differs and cannot go to the person, because their sector and region belong to the
     * old governorate (owner request 2026-12-22): then «بيانات الملف» records the study on the file's governorate and
     * leaves the person's place as it is. The file's own place must still be consistent.
     *
     * @param  array{blanks: array<string, mixed>, differing: list<string>}  $compared
     */
    private function studyGovernorateOnly(CaseImportRow $row, Person $person, array $compared): bool
    {
        if (! in_array('governorate_id', $compared['differing'], true) || $this->fileKeepsHierarchy($row, $person, $compared)) {
            return false;
        }

        return $this->lookups->consistent($this->id($row->person, 'governorate_id'), $this->id($row->person, 'sector_id'), $this->id($row->person, 'region_id'));
    }

    /**
     * @param  array{blanks: array<string, mixed>, differing: list<string>}  $compared
     * @return bool whether the place stays consistent when the file's values replace the registry's
     */
    private function fileKeepsHierarchy(CaseImportRow $row, Person $person, array $compared): bool
    {
        $place = $this->effective($person, $compared['blanks']);
        foreach (array_intersect(array_keys(self::COLUMN_OF_FIELD), $compared['differing']) as $field) {
            $place[$field] = $row->person[$field];
        }

        return $this->lookups->consistent($this->id($place, 'governorate_id'), $this->id($place, 'sector_id'), $this->id($place, 'region_id'));
    }

    /** @return list<CaseImportIssue> gender and marital status are required only when the person has no value */
    private function missingForPerson(CaseImportRow $row, Person $person): array
    {
        $errors = [];
        foreach (['gender', 'marital_status'] as $key) {
            $stored = $person->getAttributes()[$key] ?? null;
            ($stored !== null && $stored !== '') || isset($row->person[$key]) || $this->hasIssue($row, $key)
                || $errors[] = CaseImportIssue::forColumn($row->number, $key, (string) __('case_study_import.errors.required_person_blank'));
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $blanks
     * @return array<string, mixed> the place of the person as it will be stored: the registry value wins
     */
    private function effective(Person $person, array $blanks): array
    {
        $place = [];
        foreach (array_keys(self::COLUMN_OF_FIELD) as $field) {
            $place[$field] = $person->getAttributes()[$field] ?? $blanks[$field] ?? null;
        }

        return $place;
    }

    /**
     * @param  array<string, mixed>  $place
     * @return list<CaseImportIssue>
     */
    private function hierarchy(CaseImportRow $row, array $place): array
    {
        $consistent = $this->lookups->consistent($this->id($place, 'governorate_id'), $this->id($place, 'sector_id'), $this->id($place, 'region_id'));

        return $consistent ? [] : [CaseImportIssue::forColumn($row->number, 'sector', (string) __('case_study_import.errors.hierarchy_mismatch'))];
    }

    /** @param  array<string, mixed>  $place */
    private function id(array $place, string $field): ?int
    {
        return isset($place[$field]) ? (int) $place[$field] : null;
    }

    /**
     * @param  array{pending: int, previous: int}|null  $count
     * @return list<CaseImportIssue>
     */
    private function history(CaseImportRow $row, ?array $count): array
    {
        $warnings = $this->idWarnings($row);
        ($count['pending'] ?? 0) > 0 && $warnings[] = new CaseImportIssue($row->number, null, (string) __('case_study_import.warnings.pending_study'));
        ($count['previous'] ?? 0) > 0 && $warnings[] = new CaseImportIssue($row->number, null, (string) __('case_study_import.warnings.previous_letters', ['count' => $count['previous']]));

        return $warnings;
    }

    /**
     * A new person is not added with a number that fails the check (owner request 2026-12-22): the registry would
     * keep a wrong id. The user may confirm a full id whose check digit alone is off (owner request 2026-12-28).
     * A person already in the registry under that number keeps the warning of idWarnings().
     *
     * @return list<CaseImportIssue>
     */
    private function newPersonIdErrors(CaseImportRow $row, ImportCorrections $corrections): array
    {
        if ($row->id->status === IdStatus::InvalidChecksum && $corrections->confirmsId($row->number, $row->id->normalized)) {
            return [];
        }

        return $this->idWarnings($row) === [] || $this->hasIssue($row, 'national_id')
            ? []
            : [CaseImportIssue::forColumn($row->number, 'national_id', (string) __('case_study_import.errors.id_not_valid_new_person'))];
    }

    /** @return list<CaseImportIssue> */
    private function idWarnings(CaseImportRow $row): array
    {
        return in_array($row->id->status, [IdStatus::InvalidChecksum, IdStatus::InvalidFormat], true)
            ? [CaseImportIssue::forColumn($row->number, 'national_id', (string) __('case_study_import.warnings.id_not_valid'))]
            : [];
    }

    private function hasIssue(CaseImportRow $row, string $key): bool
    {
        foreach ($row->issues as $issue) {
            if ($issue->column === CaseImportColumns::HEADERS[$key]) {
                return true;
            }
        }

        return false;
    }
}
