<?php

namespace App\Services\Governorate\Cases;

use App\Models\Person;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\CaseImportIssue;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\CaseStudies\CaseImportRow;
use App\Services\Import\CaseStudies\CaseImportRowParser;
use App\Services\Import\CaseStudies\CaseImportSheet;

/**
 * Checks every row of the governorate's file against the registry (#263). The people and their open requests are read
 * once for the whole file, in the governorate of the account only; the checks of a row never query.
 */
class GovernorateCaseImportAnalyzer
{
    public function __construct(
        private readonly CaseImportRowParser $parser,
        private readonly PersonRepository $persons,
        private readonly MemberRequestRepository $requests,
        private readonly FilledFieldGuard $guard,
        private readonly GovernorateCaseAttributes $attributes,
        private readonly GovernorateCaseReviews $reviews,
    ) {}

    public function analyze(CaseImportSheet $sheet, int $governorateId): CaseImportPlan
    {
        $columns = CaseImportColumns::resolve($sheet->header, GovernorateCaseColumns::KEYS, GovernorateCaseColumns::REQUIRED);
        if ($columns['errors'] !== []) {
            return CaseImportPlan::fileFailed(...$columns['errors']);
        }

        $rows = $this->parseRows($sheet, $columns['map']);
        $people = $this->peopleOf($rows, $governorateId);
        $open = array_flip($this->requests->personIdsWithOpenRequest(array_values(array_map(fn (Person $person): int => (int) $person->getKey(), $people))));
        $errors = [];
        $warnings = [];
        $planned = [];
        $seen = [];

        foreach ($rows as $row) {
            $key = $row->id->normalized ?? $row->id->raw;
            $person = $row->id->normalized === null ? null : ($people[$row->id->normalized] ?? null);
            $checked = $this->check($row, $person, $open);

            $errors = [...$errors, ...$row->issues, ...$this->duplicate($row, $key, $seen), ...$checked['errors']];
            $warnings = [...$warnings, ...$checked['warnings']];
            $checked['planned'] === null || $planned[] = $checked['planned'];
            $key === null || $seen[$key] ??= $row->number;
        }

        return new CaseImportPlan([], $errors, $warnings, $planned);
    }

    /**
     * @param  array<int, string>  $map  column index => key
     * @return list<CaseImportRow>
     */
    private function parseRows(CaseImportSheet $sheet, array $map): array
    {
        $parsed = [];
        foreach ($sheet->keyed($map) as $number => $cells) {
            $parsed[] = $this->parser->parse($number, $cells);
        }

        return $parsed;
    }

    /**
     * @param  list<CaseImportRow>  $rows
     * @return array<string, Person> by national id
     */
    private function peopleOf(array $rows, int $governorateId): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (CaseImportRow $row): ?string => $row->id->normalized, $rows))));
        if ($ids === []) {
            return [];
        }

        $people = [];
        foreach ($this->persons->activeInGovernorateByNationalIds($ids, $governorateId) as $person) {
            $people[(string) $person->national_id] = $person;
        }

        return $people;
    }

    /**
     * @param  array<int, int>  $open  person id => index, the people with an open request
     * @return array{errors: list<CaseImportIssue>, warnings: list<CaseImportIssue>, planned: CaseImportPlanRow|null}
     */
    private function check(CaseImportRow $row, ?Person $person, array $open): array
    {
        if ($row->id->normalized === null && $row->id->raw === null) {
            return ['errors' => [], 'warnings' => [], 'planned' => null];
        }
        if ($person === null) {
            return $this->refused(CaseImportIssue::forColumn($row->number, 'national_id', (string) __('governorate_cases.errors.not_in_governorate')));
        }
        if (isset($open[(int) $person->getKey()])) {
            return $this->refused(CaseImportIssue::forColumn($row->number, 'national_id', (string) __('governorate_cases.errors.open_request')));
        }

        $errors = $this->missing($row, $person);

        return ['errors' => $errors, 'warnings' => $this->differing($row, $person), 'planned' => new CaseImportPlanRow($row, $person, [])];
    }

    /** @return array{errors: list<CaseImportIssue>, warnings: list<CaseImportIssue>, planned: null} */
    private function refused(CaseImportIssue $issue): array
    {
        return ['errors' => [$issue], 'warnings' => [], 'planned' => null];
    }

    /** @return list<CaseImportIssue> gender and marital status are needed when neither the registry nor the file has them */
    private function missing(CaseImportRow $row, Person $person): array
    {
        return array_map(
            fn (string $key): CaseImportIssue => CaseImportIssue::forColumn($row->number, $key, (string) __('case_study_import.errors.required_person_blank')),
            $this->attributes->missing($person, $row->person),
        );
    }

    /** @return list<CaseImportIssue> */
    private function differing(CaseImportRow $row, Person $person): array
    {
        return array_map(fn (string $field): CaseImportIssue => CaseImportIssue::forColumn(
            $row->number,
            $field,
            (string) ($this->reviews->records($field) ? __('governorate_cases.warnings.differs_recorded') : __('case_study_import.warnings.differs_from_registry')),
        ), $this->guard->compare($person, $row->person)['differing']);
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
}
