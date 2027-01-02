<?php

namespace App\Services\Governorate\Cases;

use App\Models\Person;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\CaseStudies\StudyMonthGuard;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\CaseImportIssue;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\CaseStudies\CaseImportRow;
use App\Services\Import\CaseStudies\CaseImportRowParser;
use App\Services\Import\CaseStudies\CaseImportSheet;
use App\Services\Import\Diff\ImportDiffDescriber;
use App\Services\Import\Diff\ImportDiffRow;
use App\Support\BusinessTime;

/**
 * Checks every row of the governorate's file against the registry (#263). The people, their open requests and who has
 * a study this month are read once for the whole file, in the governorate of the account only; the checks of a row never query.
 */
class GovernorateCaseImportAnalyzer
{
    public function __construct(
        private readonly CaseImportRowParser $parser,
        private readonly PersonRepository $persons,
        private readonly MemberRequestRepository $requests,
        private readonly FilledFieldGuard $guard,
        private readonly GovernorateCaseAttributes $attributes,
        private readonly ImportDiffDescriber $differences,
        private readonly StudyMonthGuard $month,
    ) {}

    public function analyze(CaseImportSheet $sheet, int $governorateId): CaseImportPlan
    {
        $columns = CaseImportColumns::resolve($sheet->header, GovernorateCaseColumns::KEYS, GovernorateCaseColumns::REQUIRED);
        if ($columns['errors'] !== []) {
            return CaseImportPlan::fileFailed(...$columns['errors']);
        }

        $cells = $sheet->keyed($columns['map']);
        $rows = $this->parseRows($cells);
        $people = $this->peopleOf($rows, $governorateId);
        $refusals = $this->refusals($people);
        $errors = [];
        $warnings = [];
        $planned = [];
        $seen = [];

        foreach ($rows as $row) {
            $key = $row->id->normalized ?? $row->id->raw;
            $person = $row->id->normalized === null ? null : ($people[$row->id->normalized] ?? null);
            $checked = $this->check($row, $person, $refusals);

            $errors = [...$errors, ...$row->issues, ...$this->duplicate($row, $key, $seen), ...$checked['errors']];
            $warnings = [...$warnings, ...$checked['warnings']];
            $checked['planned'] === null || $planned[] = $checked['planned'];
            $key === null || $seen[$key] ??= $row->number;
        }

        return new CaseImportPlan([], CaseImportIssue::annotate($errors, $cells), $warnings, $planned);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cells  Excel row number => column key => cell
     * @return list<CaseImportRow>
     */
    private function parseRows(array $cells): array
    {
        $parsed = [];
        foreach ($cells as $number => $byKey) {
            $parsed[] = $this->parser->parse($number, $byKey);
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

        $unmatched = array_values(array_filter($ids, fn (string $id): bool => ! isset($people[$id])));
        $unchecked = $unmatched === [] ? [] : $this->persons->uncheckedInGovernorateByNationalIds($unmatched, $governorateId);
        foreach ($unchecked as $person) {
            $people[(string) $person->national_id_raw] ??= $person;
        }

        return $people;
    }

    /**
     * @param  array<string, Person>  $people
     * @return array<int, string> person id => the message, for those with an open request or a study this month
     */
    private function refusals(array $people): array
    {
        $ids = array_values(array_map(fn (Person $person): int => (int) $person->getKey(), $people));
        $today = BusinessTime::today()->toDateString();

        return array_fill_keys($this->requests->personIdsWithOpenRequest($ids), (string) __('governorate_cases.errors.open_request'))
            + array_fill_keys($this->month->taken($ids, $today), $this->month->message($today));
    }

    /**
     * @param  array<int, string>  $refusals  person id => why no case may be added for them now
     * @return array{errors: list<CaseImportIssue>, warnings: list<CaseImportIssue>, planned: CaseImportPlanRow|null}
     */
    private function check(CaseImportRow $row, ?Person $person, array $refusals): array
    {
        if ($row->id->normalized === null && $row->id->raw === null) {
            return ['errors' => [], 'warnings' => [], 'planned' => null];
        }
        if ($person === null) {
            // An id outside the governorate's people is shown for a skip: the case stays with the committee.
            return ['errors' => [], 'warnings' => [], 'planned' => new CaseImportPlanRow($row, null, [], $this->differences->missing($row, false))];
        }
        $refusal = $refusals[(int) $person->getKey()] ?? null;
        if ($refusal !== null) {
            return $this->refused(CaseImportIssue::forColumn($row->number, 'national_id', $refusal));
        }

        $errors = $this->missing($row, $person);

        return ['errors' => $errors, 'warnings' => [], 'planned' => new CaseImportPlanRow($row, $person, [], $this->difference($row, $person))];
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

    private function difference(CaseImportRow $row, Person $person): ?ImportDiffRow
    {
        $differing = $this->guard->compare($person, $row->person)['differing'];

        return $differing === [] ? null : $this->differences->differing($row, $person, $differing, false);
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
