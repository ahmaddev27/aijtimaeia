<?php

namespace App\Services\Councils;

use App\Enums\DataReviewType;
use App\Enums\IdStatus;
use App\Models\Person;
use App\Services\Import\LookupResolver;
use App\Services\Import\SourceRecordDraft;

/**
 * Decides, from the file and what the registry holds, what each row does. It reads nothing and writes nothing, so a dry
 * run and a real run make the same decisions and the report counts what the real run will do. One instance plans one file.
 */
final class CouncilsPlanner
{
    private const REVIEW_COUNTERS = [
        'name_conflict' => 'reviews_name_conflict', 'invalid_id' => 'reviews_invalid_id', 'missing_id' => 'reviews_missing_id',
        'duplicate_id_different_name' => 'reviews_duplicate_id', 'governorate_conflict' => 'reviews_governorate_conflict',
        'lookup_unresolved' => 'reviews_lookup_unresolved',
    ];

    /** A row without a valid id is tied to a person of the same name when the id is this close to the registry one. */
    private const ID_DISTANCE = 2;

    private CouncilsState $state;

    private CouncilsReport $report;

    private string $sheet;

    /** @var list<array{0: ?int, 1: ?int}> the governorate of the nearest anchor above and below each row */
    private array $neighbours;

    /** @var array<int, array{0: Person, 1: ?string, 2: bool}> row index => the person the row is tied to, how (kept on its record), and whether the exact name rule is new */
    private array $agreed = [];

    /** @var array<int, true> people the exact-name rule or an earlier run already tied to a row: the later name rules never take them */
    private array $claimed = [];

    /** @var array<int, Person> */
    private array $peopleById;

    /** @var array<int, true> people already planned by an earlier row of this file */
    private array $seen;

    /** @var array<int, true> people a row of the file reaches by a valid id: a name fallback may never take them */
    private array $reserved;

    public function __construct(
        private readonly BlockGovernorates $blockGovernorates,
        private readonly DuplicateIds $duplicateIds,
        private readonly ExistingPersonPlanner $existing,
    ) {}

    public function plan(CouncilsFile $file, CouncilsState $state, bool $dryRun): CouncilsPlan
    {
        $verdicts = $this->duplicateIds->classify($file->rows, $state->people);
        $this->start($file, $state, $dryRun, $verdicts);
        $rows = [];

        foreach ($file->rows as $index => $row) {
            $this->report->count('rows');
            $plan = $this->planRow($row, $index, $verdicts[$index] ?? null);
            $plan === null || $rows[] = $plan;
        }

        $this->report->count('records_written', count(array_filter($rows, fn (RowPlan $plan): bool => $plan->recordChanged)));

        return new CouncilsPlan($rows, $this->report);
    }

    /** @param  array<int, string>  $verdicts */
    private function start(CouncilsFile $file, CouncilsState $state, bool $dryRun, array $verdicts): void
    {
        $this->state = $state;
        $this->report = new CouncilsReport($dryRun);
        $this->sheet = mb_substr($file->sheet, 0, 100);
        $this->reserved = $this->reservedPeople($file, $state, $verdicts);
        $this->peopleById = $state->byId;
        $this->seen = [];
        $this->claimed = [];

        foreach ($file->warnings as $warning) {
            $this->report->warn($warning);
        }

        foreach ($state->people as $person) {
            $this->peopleById[$person->id] = $person;
        }

        // Blocks are fixed from the valid ids and the first name rule only, before the later name rules use them.
        $this->agreed = $this->agreedPeople($file, $verdicts);
        $this->claimed = array_fill_keys(array_map(fn (array $entry): int => $entry[0]->id, $this->agreed), true);
        // Only the exact-name rule anchors; a person tied by the governorate or family-name rule must not move the blocks, on a re-run either.
        $resolved = array_map(fn (array $entry): Person => $entry[0], array_filter($this->agreed, fn (array $entry): bool => $entry[1] === 'name'));
        $this->neighbours = $this->blockGovernorates->neighbours($file->rows, $state->people, $state->createdHere, $resolved, $verdicts);
    }

    /**
     * The rows without a usable id that the exact name and a phone or an id tie to one registry person.
     *
     * @param  array<int, string>  $verdicts
     * @return array<int, array{0: Person, 1: ?string, 2: bool}>
     */
    private function agreedPeople(CouncilsFile $file, array $verdicts): array
    {
        $agreed = [];

        foreach ($file->rows as $index => $row) {
            $usable = ($verdicts[$index] ?? null) === null && $row->id->status === IdStatus::Valid;
            $found = $usable || ($verdicts[$index] ?? null) === DuplicateIds::SKIP ? null : $this->agreement($row);
            $found === null || $agreed[$index] = $found;
        }

        return $agreed;
    }

    /** @return ?array{0: Person, 1: ?string, 2: bool} */
    private function agreement(CouncilRow $row): ?array
    {
        $person = $this->positioned($row);

        if ($person !== null) {
            return [$person, $this->state->records[CouncilsState::recordKey($this->sheet, $row->rowNumber)][2] ?? null, false];
        }

        $person = $this->councilMember($row);

        if ($person !== null) {
            return [$person, 'member', false];
        }

        $person = $this->uniqueByName($row);

        return $person !== null && $this->agrees($row, $person) ? [$person, 'name', true] : null;
    }

    /**
     * Every live person a normal valid-id row will plan. A bad-id row earlier in the file must not take one of them by name.
     *
     * @param  array<int, string>  $verdicts
     * @return array<int, true>
     */
    private function reservedPeople(CouncilsFile $file, CouncilsState $state, array $verdicts): array
    {
        $reserved = [];

        foreach ($file->rows as $index => $row) {
            $person = isset($verdicts[$index]) || $row->validId() === null ? null : ($state->people[$row->validId()] ?? null);
            $person === null || $person->trashed() || $reserved[$person->id] = true;
        }

        return $reserved;
    }

    private function planRow(CouncilRow $row, int $index, ?string $verdict): ?RowPlan
    {
        if ($verdict === DuplicateIds::SKIP) {
            $this->report->flag('duplicate_ids', $row);

            return null;
        }

        if ($verdict === DuplicateIds::FALLBACK) {
            return $this->withoutUsableId($row, $index, 'duplicate_ids', DataReviewType::DuplicateIdDifferentName, IdStatus::InvalidFormat);
        }

        return match ($row->id->status) {
            IdStatus::Valid => $this->planValid($row, $index),
            IdStatus::Missing => $this->withoutUsableId($row, $index, 'missing_ids', DataReviewType::MissingId, IdStatus::Missing),
            default => $this->withoutUsableId($row, $index, 'invalid_ids', DataReviewType::InvalidId, $row->id->status),
        };
    }

    private function planValid(CouncilRow $row, int $index): ?RowPlan
    {
        $this->report->count('valid_ids');
        $row->phoneDiscarded && $this->report->count('phones_discarded');
        $person = $this->state->people[(string) $row->id->normalized] ?? null;

        return match (true) {
            $person === null => $this->planNew($row, $index),
            default => $this->planPerson($row, $index, $person),
        };
    }

    private function planPerson(CouncilRow $row, int $index, Person $person, ?string $resolvedBy = null): ?RowPlan
    {
        if ($person->trashed()) {
            $this->report->reject('deleted_people', $row);

            return null;
        }

        if (isset($this->seen[$person->id])) {
            return $this->samePersonAgain($row, $person, $resolvedBy);
        }

        $this->seen[$person->id] = true;

        return $this->existing->plan($row, $person, $this->state, $this->report, $this->sheet, $this->governorateOf($row, $index)[0], $resolvedBy);
    }

    /**
     * A second row tied to a person an earlier row already planned. It is never dropped silently: it is counted and listed
     * by serial, recorded against that person, and a review tells staff the file names them twice. Nothing else is written
     * for it, so the person's phones and name are decided by the first row alone.
     */
    private function samePersonAgain(CouncilRow $row, Person $person, ?string $resolvedBy): RowPlan
    {
        $this->report->flag('same_person_rows', $row);
        $key = CouncilsState::reviewKey($person->id, DataReviewType::NameConflict->value, 'full_name');
        $reviews = isset($this->state->openedReviews[$key]) ? [] : [$this->review(DataReviewType::NameConflict, 'full_name', $person->full_name, $row->name)];
        $known = $this->state->records[CouncilsState::recordKey($this->sheet, $row->rowNumber)] ?? null;
        $recordChanged = $known === null || $known[0] !== $row->hash || $known[1] !== $person->id;

        return new RowPlan($row, SourceRecordDraft::UNCHANGED, $person, [], false, null, null, $reviews, $recordChanged, null, IdStatus::Valid, null, $resolvedBy);
    }

    private function planNew(CouncilRow $row, int $index): ?RowPlan
    {
        $this->report->count('new');

        return $this->create($row, $index, $row->id->normalized, IdStatus::Valid, null, []);
    }

    /** A row whose id cannot be trusted: it is a person already in the registry when the name and a phone or the id agree. */
    private function withoutUsableId(CouncilRow $row, int $index, string $counter, DataReviewType $type, IdStatus $status): ?RowPlan
    {
        $this->report->flag($counter, $row);
        $found = $this->resolved($row, $index);

        if ($found !== null) {
            return $this->planPerson($row, $index, $found[0], $found[1]);
        }

        $raw = $row->id->raw === null || $row->id->raw === '' ? null : mb_substr($row->id->raw, 0, 40);
        $lead = [$this->review($type, 'national_id', null, $raw)];

        return $this->create($row, $index, null, $status, $raw, $lead);
    }

    /**
     * The person an earlier run made or matched for this very row, while the row has not changed. It needs no check against
     * the reserved people: the run that wrote the record already kept them apart, and the row has not changed since.
     */
    private function positioned(CouncilRow $row): ?Person
    {
        $record = $this->state->records[CouncilsState::recordKey($this->sheet, $row->rowNumber)] ?? null;

        return $record === null || $record[0] !== $row->hash || $record[1] === null ? null : ($this->peopleById[$record[1]] ?? null);
    }

    /** A re-saved file changes the hash or the row number; the person this list created from such a row is still the same one. */
    private function councilMember(CouncilRow $row): ?Person
    {
        $members = array_values(array_filter(
            $this->state->byName[$row->nameKey] ?? [],
            fn (Person $person): bool => $person->national_id === null && isset($this->state->roleHolders[$person->id]) && ! isset($this->reserved[$person->id]),
        ));

        return count($members) === 1 ? $members[0] : null;
    }

    /**
     * The registry person a row without a usable id is, by the rules in order, and how it was found; or null.
     *
     * @return ?array{0: Person, 1: ?string}
     */
    private function resolved(CouncilRow $row, int $index): ?array
    {
        if (isset($this->agreed[$index])) {
            $this->agreed[$index][2] && $this->report->count('resolved_by_name');

            return [$this->agreed[$index][0], $this->agreed[$index][1]];
        }

        $byGovernorate = $this->byGovernorate($row, $index);

        if ($byGovernorate !== null) {
            return [$byGovernorate, 'governorate'];
        }

        $byFamily = $this->byFirstAndFamilyName($row);

        return $byFamily === null ? null : [$byFamily, 'family'];
    }

    /** The one live person of that exact name, provided nobody else holds it and no other row has a claim on them. */
    private function uniqueByName(CouncilRow $row): ?Person
    {
        $holders = $this->state->byName[$row->nameKey] ?? [];

        return count($holders) === 1 ? $this->free($holders[0]) : null;
    }

    /** The person, unless a valid-id row or another row's exact-name match already has them. */
    private function free(Person $person): ?Person
    {
        return isset($this->reserved[$person->id]) || isset($this->claimed[$person->id]) ? null : $person;
    }

    /**
     * The exact name, and the person's governorate is the one of a neighbour above or below the row, wherever the two
     * differ: at a change between two blocks as well as at the ends of the file, where only one exists.
     */
    private function byGovernorate(CouncilRow $row, int $index): ?Person
    {
        $person = $this->uniqueByName($row);
        $governorate = $person?->governorate_id === null ? null : (int) $person->governorate_id;

        if ($person === null || $governorate === null || ! in_array($governorate, $this->neighbours[$index], true)) {
            return null;
        }

        $this->report->count('resolved_by_name_governorate');

        return $person;
    }

    /** No exact name at all: the first and the family name, with a phone or an id that agrees, tie the row to one person. */
    private function byFirstAndFamilyName(CouncilRow $row): ?Person
    {
        if (isset($this->state->byName[$row->nameKey])) {
            return null;
        }

        $candidates = array_values(array_filter($this->state->familyMatches[$row->nameKey] ?? [], fn (Person $person): bool => $this->agrees($row, $person)));
        $person = count($candidates) === 1 ? $this->free($candidates[0]) : null;
        $person === null || $this->report->count('resolved_by_family_name');

        return $person;
    }

    private function agrees(CouncilRow $row, Person $person): bool
    {
        if ($row->phone !== null && ($row->phone === $person->phone_primary || $row->phone === $person->phone_secondary)) {
            return true;
        }

        $digits = preg_replace('/\D/', '', (string) $row->id->raw) ?? '';

        return $digits !== '' && $person->national_id !== null && levenshtein($digits, $person->national_id) <= self::ID_DISTANCE;
    }

    /**
     * @param  list<PlannedReview>  $reviews  the reviews that come with the way the row got here
     */
    private function create(CouncilRow $row, int $index, ?string $nationalId, IdStatus $status, ?string $raw, array $reviews): ?RowPlan
    {
        if ($row->name === '') {
            $this->report->reject('new_without_name', $row);

            return null;
        }

        $nationalId === null && $this->report->flag('created_without_id', $row);
        [$governorate, $source] = $this->governorateOf($row, $index);
        $reviews = [...$reviews, ...$this->creationReviews($row, $governorate, $source)];

        $this->report->count('people_created');
        $this->report->count('roles_added');

        return new RowPlan($row, SourceRecordDraft::CREATED, null, [], true, null, $governorate, $reviews, true, $nationalId, $status, $raw, 'created');
    }

    /** @return list<PlannedReview> */
    private function creationReviews(CouncilRow $row, ?int $governorate, ?string $source): array
    {
        $reviews = [];
        $holder = ($this->state->byName[$row->nameKey] ?? [])[0] ?? null;

        $source === null || $this->report->count('governorate_by_'.$source);

        if ($governorate === null) {
            $this->report->flag('governorate_unresolved', $row);
            $reviews[] = $this->review(DataReviewType::LookupUnresolved, 'governorate', null, $row->governorate === '' ? null : $row->governorate);
        }

        $holder === null || $reviews[] = $this->review(DataReviewType::NameConflict, 'full_name', $holder->full_name, $row->name);

        return $reviews;
    }

    /**
     * The governorate of a row: its own column when that resolves, else the one of its block.
     *
     * @return array{0: ?int, 1: ?string} the governorate and where it came from, "column" or "block"
     */
    private function governorateOf(CouncilRow $row, int $index): array
    {
        $fromColumn = $row->governorate === '' ? null : $this->state->lookups->find(LookupResolver::GOVERNORATE, LookupResolver::normalize($row->governorate), 0);

        return match (true) {
            $fromColumn !== null => [$fromColumn, 'column'],
            BlockGovernorates::shared($this->neighbours[$index]) !== null => [BlockGovernorates::shared($this->neighbours[$index]), 'block'],
            default => [null, null],
        };
    }

    private function review(DataReviewType $type, string $field, ?string $existing, ?string $incoming): PlannedReview
    {
        $this->report->count('reviews_opened');
        $this->report->count(self::REVIEW_COUNTERS[$type->value]);

        return new PlannedReview($type, $field, $existing, $incoming);
    }
}
