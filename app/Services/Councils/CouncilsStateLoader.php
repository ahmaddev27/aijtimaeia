<?php

namespace App\Services\Councils;

use App\Enums\RoleSource;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use App\Services\Import\AliasEntryLoader;
use App\Services\Import\LookupResolver;
use App\Services\Import\SourceRecordDraft;
use Illuminate\Support\Facades\DB;

/**
 * Reads, with a handful of queries and none per row, everything the planner needs to know: the people behind the ids, the
 * people holding a name, who holds the role, and what an earlier run recorded and opened. The people are found without a
 * lock, then read once more by primary key (locked in a real run) so the plan is made from the rows that stay locked.
 */
final class CouncilsStateLoader
{
    private const CHUNK = 500;

    /** Names per exact-lookup statement. */
    private const NAME_CHUNK = 200;

    private const COLUMNS = ['id', 'national_id', 'full_name', 'search_name', 'address', 'phone_primary', 'phone_secondary', 'other_names', 'governorate_id', 'deleted_at'];

    /**
     * @param  list<string>  $aliasFiles  local CSV files of governorate aliases, read after the seeded ones
     * @param  bool  $lockPeople  a real run locks the rows it may change (inside its transaction)
     */
    public function load(CouncilsFile $file, RoleSource $source, array $aliasFiles = [], bool $lockPeople = false): CouncilsState
    {
        $records = $this->records($source);
        $sheet = mb_substr($file->sheet, 0, 100);
        $byNationalId = $this->idsByNationalId($file->rows);
        $byNameIds = $this->idsByName($file->rows, $byNationalId);
        $recordedIds = $this->recordedIds($file->rows, $records, $sheet);
        $familyIds = $this->idsByFirstAndFamilyName($file->rows, $byNationalId, $byNameIds);
        $wanted = array_values(array_unique([...array_values($byNationalId), ...array_merge([], ...array_values($byNameIds)), ...array_merge([], ...array_values($familyIds)), ...$recordedIds]));
        $loaded = $this->read($wanted, $lockPeople);
        $people = $this->peopleByNationalId($loaded, $byNationalId);
        $byName = $this->namesHeld($loaded, $byNameIds);
        $byId = array_diff_key(array_intersect_key($loaded, array_flip($recordedIds)), array_flip(array_map(fn (Person $person): int => $person->id, $people)));
        $ids = array_keys($loaded);

        return new CouncilsState(
            $people, $byId, $byName, $this->familyHeld($loaded, $familyIds), $this->roleHolders($ids, $source), $this->openedReviews($ids, $source),
            $this->createdHere($ids, $source), $records, $this->lookups($aliasFiles),
        );
    }

    /**
     * Without a lock, so a missing id does not gap-lock the index.
     *
     * @param  list<CouncilRow>  $rows
     * @return array<string, int> national id => person id, soft-deleted people included
     */
    private function idsByNationalId(array $rows): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn (CouncilRow $row): ?string => $row->validId(), $rows))));
        $found = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (Person::withTrashed()->whereIn('national_id', $chunk)->get(['id', 'national_id']) as $person) {
                $found[(string) $person->national_id] = $person->id;
            }
        }

        return $found;
    }

    /**
     * Live people whose approved name equals a name of the file, for every row that no id decides. This is an exact
     * lookup on the column, never the FULLTEXT index: that index lost 1,867 people on 2026-12-16, and a person it misses
     * here would be created twice. It scans the table a few times, which a one-off list can afford.
     *
     * @param  list<CouncilRow>  $rows
     * @param  array<string, int>  $byNationalId
     * @return array<string, list<int>> search name => person ids
     */
    private function idsByName(array $rows, array $byNationalId): array
    {
        $counts = array_count_values(array_filter(array_map(fn (CouncilRow $row): ?string => $row->validId(), $rows)));
        $wanted = [];

        foreach ($rows as $row) {
            $id = $row->validId();
            $decided = $id !== null && isset($byNationalId[$id]) && $counts[$id] === 1;
            $decided || $row->nameKey === '' || $wanted[$row->nameKey] = $row->nameKey;
        }

        $found = [];

        foreach (array_chunk(array_values($wanted), self::NAME_CHUNK) as $chunk) {
            foreach (Person::query()->whereNull('deleted_at')->whereIn('search_name', $chunk)->get(['id', 'search_name']) as $person) {
                $found[(string) $person->search_name][] = $person->id;
            }
        }

        return $found;
    }

    /**
     * For a row with no usable id and no exact name in the registry: live people with the same first and family name. One
     * LIKE statement per such row, which a one-off list of a few dozen rows can afford.
     *
     * @param  list<CouncilRow>  $rows
     * @param  array<string, int>  $byNationalId
     * @param  array<string, list<int>>  $byNameIds
     * @return array<string, list<int>> search name => person ids
     */
    private function idsByFirstAndFamilyName(array $rows, array $byNationalId, array $byNameIds): array
    {
        $repeated = array_keys(array_filter(array_count_values(array_filter(array_map(fn (CouncilRow $row): ?string => $row->validId(), $rows))), fn (int $count): bool => $count > 1));
        $found = [];
        $seen = [];

        foreach ($rows as $row) {
            $tokens = explode(' ', $row->nameKey);
            $usable = $row->validId() !== null && ! in_array($row->validId(), $repeated, true);
            // A repeat of the same name under the same id is skipped by the plan, so it needs no candidates.
            $again = $row->validId() !== null && isset($seen[$row->validId().'|'.$row->nameKey]);
            $row->validId() === null || $seen[$row->validId().'|'.$row->nameKey] = true;

            if ($usable || $again || count($tokens) < 2 || isset($byNameIds[$row->nameKey]) || isset($found[$row->nameKey])) {
                continue;
            }

            $query = Person::query()->whereNull('deleted_at')
                ->where('search_name', 'like', addcslashes($tokens[0], '%_\\').' %')
                ->where('search_name', 'like', '% '.addcslashes(end($tokens), '%_\\'));
            $found[$row->nameKey] = $query->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
        }

        return array_filter($found);
    }

    /**
     * The comparison is made again in PHP on the locked rows: LIKE ignores accents and case, the plan must not.
     *
     * @param  array<int, Person>  $loaded
     * @param  array<string, list<int>>  $familyIds
     * @return array<string, list<Person>>
     */
    private function familyHeld(array $loaded, array $familyIds): array
    {
        $held = [];

        foreach ($familyIds as $name => $ids) {
            $tokens = explode(' ', $name);

            foreach ($ids as $id) {
                $person = $loaded[$id] ?? null;
                $own = $person === null ? [] : explode(' ', (string) $person->search_name);
                $person === null || $person->trashed() || count($own) < 2 || $own[0] !== $tokens[0] || end($own) !== end($tokens) || $held[$name][] = $person;
            }
        }

        return $held;
    }

    /**
     * The people an earlier run of this list tied to a row that has not changed since: that is how a row without a usable
     * id finds the person it created, so a second run does not create it again.
     *
     * @param  list<CouncilRow>  $rows
     * @param  array<string, array{0: string, 1: ?int, 2: ?string}>  $records
     * @return list<int>
     */
    private function recordedIds(array $rows, array $records, string $sheet): array
    {
        $wanted = [];

        foreach ($rows as $row) {
            $record = $records[CouncilsState::recordKey($sheet, $row->rowNumber)] ?? null;
            $record !== null && $record[0] === $row->hash && $record[1] !== null && $wanted[$record[1]] = $record[1];
        }

        return array_values($wanted);
    }

    /**
     * Reads the people by primary key, in id order so two runs lock in the same order.
     *
     * @param  list<int>  $ids
     * @return array<int, Person>
     */
    private function read(array $ids, bool $lock): array
    {
        sort($ids);
        $people = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $query = Person::withTrashed()->whereIn('id', $chunk)->orderBy('id');
            $lock && $query->lockForUpdate();

            foreach ($query->get(self::COLUMNS) as $person) {
                $people[$person->id] = $person;
            }
        }

        return $people;
    }

    /**
     * @param  array<int, Person>  $loaded
     * @param  array<string, int>  $byNationalId
     * @return array<string, Person>
     */
    private function peopleByNationalId(array $loaded, array $byNationalId): array
    {
        $people = [];

        foreach ($byNationalId as $nationalId => $id) {
            isset($loaded[$id]) && (string) $loaded[$id]->national_id === (string) $nationalId && $people[$nationalId] = $loaded[$id];
        }

        return $people;
    }

    /**
     * The exact comparison is made again on the locked rows, in case a name changed since the lookup.
     *
     * @param  array<int, Person>  $loaded
     * @param  array<string, list<int>>  $byNameIds
     * @return array<string, list<Person>> search name => live people holding exactly that name, oldest first
     */
    private function namesHeld(array $loaded, array $byNameIds): array
    {
        $held = [];

        foreach ($byNameIds as $name => $ids) {
            foreach ($ids as $id) {
                $person = $loaded[$id] ?? null;
                $person === null || $person->trashed() || (string) $person->search_name !== $name || $held[$name][] = $person;
            }

            isset($held[$name]) && usort($held[$name], fn (Person $a, Person $b): int => $a->id <=> $b->id);
        }

        return $held;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true> people this list created in an earlier run
     */
    private function createdHere(array $ids, RoleSource $source): array
    {
        $created = [];

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (SourceRecord::query()->where('source', $source->value)->where('outcome', SourceRecordDraft::CREATED)->whereIn('person_id', $chunk)->pluck('person_id') as $id) {
                $created[(int) $id] = true;
            }
        }

        return $created;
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

    /** @return array<string, array{0: string, 1: ?int, 2: ?string}> */
    private function records(RoleSource $source): array
    {
        $records = [];

        $columns = ['sheet_name', 'row_number', 'row_hash', 'person_id', DB::raw("raw_data->>'$.resolved_by' as resolved_by")];

        foreach (SourceRecord::query()->where('source', $source->value)->get($columns) as $record) {
            $records[CouncilsState::recordKey($record->sheet_name, (int) $record->row_number)] = [
                $record->row_hash, $record->person_id === null ? null : (int) $record->person_id, $record->getAttribute('resolved_by'),
            ];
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
