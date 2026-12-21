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

    /** @var list<?int> */
    private array $blocks;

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
        $this->blocks = $this->blockGovernorates->forRows($file->rows, $state->people, $state->createdHere);
        $this->reserved = $this->reservedPeople($file, $state, $verdicts);
        $this->peopleById = $state->byId;
        $this->seen = [];

        foreach ($file->warnings as $warning) {
            $this->report->warn($warning);
        }

        foreach ($state->people as $person) {
            $this->peopleById[$person->id] = $person;
        }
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

    private function planPerson(CouncilRow $row, int $index, Person $person): ?RowPlan
    {
        if ($person->trashed()) {
            $this->report->reject('deleted_people', $row);

            return null;
        }

        if (isset($this->seen[$person->id])) {
            $this->report->flag('duplicate_ids', $row);

            return null;
        }

        $this->seen[$person->id] = true;

        return $this->existing->plan($row, $person, $this->state, $this->report, $this->sheet, $this->governorateOf($row, $index)[0]);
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
        $person = $this->positioned($row) ?? $this->councilMember($row) ?? $this->byName($row);

        if ($person !== null) {
            return $this->planPerson($row, $index, $person);
        }

        $raw = $row->id->raw === null || $row->id->raw === '' ? null : mb_substr($row->id->raw, 0, 40);
        $lead = [$this->review($type, 'national_id', null, $raw)];

        return $this->create($row, $index, null, $status, $raw, $lead);
    }

    /** The person an earlier run made or matched for this very row, while the row has not changed. */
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

    private function byName(CouncilRow $row): ?Person
    {
        $candidates = array_values(array_filter($this->state->byName[$row->nameKey] ?? [], fn (Person $person): bool => ! isset($this->reserved[$person->id])));
        $person = count($candidates) === 1 ? $candidates[0] : null;

        if ($person === null || ! $this->agrees($row, $person)) {
            return null;
        }

        $this->report->count('resolved_by_name');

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

        return new RowPlan($row, SourceRecordDraft::CREATED, null, [], true, null, $governorate, $reviews, true, $nationalId, $status, $raw);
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
            $this->blocks[$index] !== null => [$this->blocks[$index], 'block'],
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
