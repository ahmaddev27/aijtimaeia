<?php

namespace App\Services\Import\CaseStudies;

use App\Enums\IdStatus;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyImportRepository;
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

    public function analyze(CaseImportSheet $sheet, CaseImportMode $mode, bool $canCreatePeople, bool $canUpdatePeople = false): CaseImportPlan
    {
        $columns = CaseImportColumns::resolve($sheet->header, null, CaseImportColumns::requiredFor($mode));
        if ($columns['errors'] !== []) {
            return CaseImportPlan::fileFailed(...$columns['errors']);
        }

        $rows = $this->parseRows($sheet, $columns['map'], $mode);
        [$people, $counts] = $this->registry($rows);
        $errors = [];
        $warnings = [];
        $planned = [];
        $seen = [];

        foreach ($rows as $row) {
            $key = $row->id->normalized ?? $row->id->raw;
            $rowErrors = [...$row->issues, ...$this->duplicate($row, $key, $seen)];
            $person = $row->id->normalized === null ? null : ($people[$row->id->normalized] ?? null);
            $plan = $person === null ? $this->newPerson($row, $canCreatePeople) : $this->knownPerson($row, $person, $counts, $canUpdatePeople);

            $errors = [...$errors, ...$rowErrors, ...$plan['errors']];
            $warnings = [...$warnings, ...$plan['warnings']];
            $plan['planned'] === null || $planned[] = $plan['planned'];
            $key === null || $seen[$key] ??= $row->number;
        }

        return new CaseImportPlan([], $errors, $warnings, $planned);
    }

    /**
     * @param  array<int, string>  $map  column index => key
     * @return list<CaseImportRow>
     */
    private function parseRows(CaseImportSheet $sheet, array $map, CaseImportMode $mode): array
    {
        $parsed = [];

        foreach ($sheet->rows as $number => $cells) {
            $byKey = [];
            foreach ($map as $index => $key) {
                $byKey[$key] = $cells[$index] ?? null;
            }
            $parsed[] = $this->parser->parse($number, $byKey, $mode);
        }

        return $parsed;
    }

    /**
     * @param  list<CaseImportRow>  $rows
     * @return array{0: array<string, Person>, 1: array<int, array{pending: int, previous: int}>}
     */
    private function registry(array $rows): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (CaseImportRow $row): ?string => $row->id->normalized, $rows))));
        $people = [];
        foreach ($this->repository->personsByNationalIds($ids) as $person) {
            $people[(string) $person->national_id] = $person;
        }

        return [$people, $this->repository->studyCountsByPerson(array_values(array_map(fn (Person $person): int => (int) $person->id, $people)))];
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

    /** @return array{errors: list<CaseImportIssue>, warnings: list<CaseImportIssue>, planned: CaseImportPlanRow|null} */
    private function newPerson(CaseImportRow $row, bool $canCreate): array
    {
        if (! $canCreate) {
            // Without the permission the row can only be skipped, so it never blocks the save (#264).
            return ['errors' => [], 'warnings' => [], 'planned' => new CaseImportPlanRow($row, null, [], $this->differences->missing($row, false))];
        }

        $errors = [];
        foreach (['full_name', 'gender', 'marital_status'] as $key) {
            isset($row->person[$key]) || $this->hasIssue($row, $key) || $errors[] = CaseImportIssue::forColumn($row->number, $key, (string) __('case_study_import.errors.required_new_person'));
        }
        $errors = [...$errors, ...$this->hierarchy($row, $row->person), ...$this->newPersonIdErrors($row)];
        $warnings = [new CaseImportIssue($row->number, null, (string) __('case_study_import.warnings.new_person'))];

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

        return ['errors' => $errors, 'warnings' => $warnings, 'planned' => new CaseImportPlanRow($row, $person, $compared['blanks'], $this->difference($row, $person, $compared, $canUpdate))];
    }

    /**
     * @param  array{blanks: array<string, mixed>, differing: list<string>}  $compared
     */
    private function difference(CaseImportRow $row, Person $person, array $compared, bool $canUpdate): ?ImportDiffRow
    {
        if ($compared['differing'] === []) {
            return null;
        }

        return $this->differences->differing($row, $person, $compared['differing'], $canUpdate && $this->fileKeepsHierarchy($row, $person, $compared));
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
     * A new person is never added with a number that fails the check (owner request 2026-12-22): the registry would
     * keep a wrong id. A person already in the registry under that number keeps the warning of idWarnings().
     *
     * @return list<CaseImportIssue>
     */
    private function newPersonIdErrors(CaseImportRow $row): array
    {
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
