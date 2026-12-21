<?php

namespace App\Services\Councils;

use App\Enums\RoleSource;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use App\Services\Import\AliasEntryLoader;
use App\Services\Import\LookupResolver;
use App\Services\Search\NameSearchTerms;

/**
 * Reads, with a handful of indexed queries and none per row, everything the planner needs to know: the people behind the
 * ids, the people holding a name, who holds the role, and what an earlier run recorded and opened.
 */
final class CouncilsStateLoader
{
    private const CHUNK = 500;

    /** Exact-name candidates are fetched by FULLTEXT, this many names per statement. */
    private const NAME_GROUPS = 40;

    /** A name needs this many indexed words to be looked up: a lone common word would return thousands of people. */
    private const MIN_NAME_WORDS = 2;

    private const COLUMNS = ['id', 'national_id', 'full_name', 'search_name', 'address', 'phone_primary', 'phone_secondary', 'other_names', 'governorate_id', 'deleted_at'];

    /**
     * @param  list<string>  $aliasFiles  local CSV files of governorate aliases, read after the seeded ones
     * @param  bool  $lockPeople  a real run locks the rows it may change (inside its transaction)
     */
    public function load(CouncilsFile $file, RoleSource $source, array $aliasFiles = [], bool $lockPeople = false): CouncilsState
    {
        $people = $this->people($file->rows, $lockPeople);
        $records = $this->records($source);
        $sheet = mb_substr($file->sheet, 0, 100);
        $byId = $this->recorded($file->rows, $records, $sheet, $people);
        $byName = $this->byName($file->rows, $people);
        $everyone = [...array_values($people), ...array_values($byId), ...array_merge([], ...array_values($byName))];
        $ids = array_values(array_unique(array_map(fn (Person $person): int => $person->id, $everyone)));

        return new CouncilsState(
            $people, $byId, $byName, $this->roleHolders($ids, $source), $this->openedReviews($ids, $source), $records, $this->lookups($aliasFiles),
        );
    }

    /**
     * @param  list<CouncilRow>  $rows
     * @return array<string, Person>
     */
    private function people(array $rows, bool $lock): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (CouncilRow $row): ?string => $row->validId(), $rows))));
        $people = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $query = Person::withTrashed()->whereIn('national_id', $chunk);
            $lock && $query->lockForUpdate();

            foreach ($query->get(self::COLUMNS) as $person) {
                $people[(string) $person->national_id] = $person;
            }
        }

        return $people;
    }

    /**
     * The people an earlier run of this list tied to a row that has not changed since: that is how a row without a usable
     * id finds the person it created, so a second run does not create it again.
     *
     * @param  list<CouncilRow>  $rows
     * @param  array<string, array{0: string, 1: ?int}>  $records
     * @param  array<string, Person>  $people
     * @return array<int, Person>
     */
    private function recorded(array $rows, array $records, string $sheet, array $people): array
    {
        $known = array_map(fn (Person $person): int => $person->id, $people);
        $wanted = [];

        foreach ($rows as $row) {
            $record = $records[CouncilsState::recordKey($sheet, $row->rowNumber)] ?? null;
            $record !== null && $record[0] === $row->hash && $record[1] !== null && ! in_array($record[1], $known, true) && $wanted[$record[1]] = $record[1];
        }

        $byId = [];

        foreach (array_chunk(array_values($wanted), self::CHUNK) as $chunk) {
            foreach (Person::withTrashed()->whereIn('id', $chunk)->get(self::COLUMNS) as $person) {
                $byId[$person->id] = $person;
            }
        }

        return $byId;
    }

    /**
     * Live people whose approved name equals a name of the file, for every row that no id decides. The candidates come
     * from the name FULLTEXT index, then the exact comparison runs here, so the table is never scanned.
     *
     * @param  list<CouncilRow>  $rows
     * @param  array<string, Person>  $people
     * @return array<string, list<Person>>
     */
    private function byName(array $rows, array $people): array
    {
        $counts = array_count_values(array_filter(array_map(fn (CouncilRow $row): ?string => $row->validId(), $rows)));
        $wanted = [];

        foreach ($rows as $row) {
            $id = $row->validId();
            $decided = $id !== null && isset($people[$id]) && $counts[$id] === 1;
            $expression = $decided ? null : $this->expression($row->nameKey);
            $expression === null || $wanted[$row->nameKey] = $expression;
        }

        $found = [];

        foreach (array_chunk($wanted, self::NAME_GROUPS, true) as $group) {
            $query = implode(' ', array_map(fn (string $expression): string => '('.$expression.')', $group));
            $candidates = Person::query()->whereNull('deleted_at')
                ->whereRaw('MATCH(search_name, other_search_names) AGAINST (? IN BOOLEAN MODE)', [$query])
                ->get(self::COLUMNS);

            foreach ($candidates->sortBy('id') as $person) {
                isset($group[(string) $person->search_name]) && $found[(string) $person->search_name][] = $person;
            }
        }

        return $found;
    }

    private function expression(string $nameKey): ?string
    {
        $terms = NameSearchTerms::fromNormalized($nameKey);
        $words = $terms->fulltext === null ? 0 : substr_count($terms->fulltext, '+');

        return $words < self::MIN_NAME_WORDS ? null : $terms->fulltext;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    private function roleHolders(array $ids, RoleSource $source): array
    {
        $holders = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (PersonRole::query()->where('source', $source->value)->whereIn('person_id', $chunk)->pluck('person_id') as $id) {
                $holders[(int) $id] = true;
            }
        }

        return $holders;
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, true>
     */
    private function openedReviews(array $ids, RoleSource $source): array
    {
        $opened = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (DataReview::query()->whereIn('person_id', $chunk)->where('incoming_source', $source->value)->get(['person_id', 'type', 'field']) as $review) {
                $opened[CouncilsState::reviewKey((int) $review->person_id, $review->type->value, (string) $review->field)] = true;
            }
        }

        return $opened;
    }

    /** @return array<string, array{0: string, 1: ?int}> */
    private function records(RoleSource $source): array
    {
        $records = [];

        foreach (SourceRecord::query()->where('source', $source->value)->get(['sheet_name', 'row_number', 'row_hash', 'person_id']) as $record) {
            $records[CouncilsState::recordKey($record->sheet_name, (int) $record->row_number)] = [$record->row_hash, $record->person_id === null ? null : (int) $record->person_id];
        }

        return $records;
    }

    /** @param  list<string>  $aliasFiles */
    private function lookups(array $aliasFiles): LookupResolver
    {
        $loader = new AliasEntryLoader;
        $entries = $loader->seeded();

        foreach ($aliasFiles as $file) {
            $entries = [...$entries, ...$loader->fromCsv($file)];
        }

        $lookups = new LookupResolver;
        $lookups->load();
        $lookups->useAliasEntries($entries);

        return $lookups;
    }
}
