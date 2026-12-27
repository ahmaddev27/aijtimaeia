<?php

namespace App\Repositories\Eloquent;

use App\Enums\LookupType;
use App\Enums\SavedListWaitReason;
use App\Models\LookupAlias;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListFile;
use App\Models\SavedListRow;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Search\NameSearchTerms;
use App\Support\ArabicNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use stdClass;

final class EloquentSavedListRepository implements SavedListRepository
{
    private const CHUNK = 500;

    private const ROWS_INDEX = 'idx_saved_list_rows_list';

    /** What a row of a file is compared with. */
    private const COMPARED_COLUMNS = [
        'id', 'full_name', 'national_id', 'national_id_raw', 'phone_primary', 'phone_secondary', 'governorate_id',
        'sector_id', 'region_id', 'org_task_id', 'gender',
    ];

    private const CARD_COLUMNS = [
        'id', 'full_name', 'national_id', 'national_id_raw', 'birth_date', 'phone_primary', 'governorate_id', 'deleted_at',
    ];

    public function paginate(int $perPage): LengthAwarePaginator
    {
        $page = SavedList::query()->with('creator:id,name')->orderByDesc('id')->paginate($perPage)->withQueryString();
        $this->attachCounts($page->items());

        return $page;
    }

    public function find(int $id): SavedList
    {
        return SavedList::query()->with(['creator:id,name', 'files'])->findOrFail($id);
    }

    public function nameTaken(string $key, ?int $exceptId = null): bool
    {
        return SavedList::query()
            ->where('name_key', $key)
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    public function fileOf(string $sha256, int $sheetIndex): ?SavedListFile
    {
        return SavedListFile::query()->with('savedList')
            ->where('file_sha256', $sha256)->where('sheet_index', $sheetIndex)->first();
    }

    public function create(array $attributes): SavedList
    {
        return SavedList::query()->create($attributes);
    }

    public function addFile(SavedList $list, array $attributes): SavedListFile
    {
        return $list->files()->create($attributes);
    }

    public function insertRows(array $rows): void
    {
        $now = now();
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            SavedListRow::query()->insert(array_map(fn (array $row): array => [
                ...$row,
                'cut_fields' => $this->encode($row['cut_fields']),
                'diff_fields' => $this->encode($row['diff_fields']),
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }
    }

    public function counts(int $listId): array
    {
        $counts = $this->withStatusCounts($this->rowsOf($listId)->toBase())->first();

        return [
            'rows' => (int) ($counts->total ?? 0),
            'ok' => (int) ($counts->ok ?? 0),
            'differs' => (int) ($counts->differs ?? 0),
            'missing' => (int) ($counts->missing ?? 0),
            'choose' => (int) ($counts->choose ?? 0),
            'people' => (int) ($counts->people ?? 0),
        ];
    }

    public function paginateRows(int $listId, ?string $q, ?string $status, ?array $onlyRowIds, int $perPage): LengthAwarePaginator
    {
        $query = $this->rowsOf($listId)->with('person')->orderBy('id');
        $this->whereSearch($query, ArabicNormalizer::forSearch($q));
        $this->whereStatus($query, $status);

        if ($onlyRowIds !== null) {
            $query->whereIn('id', $onlyRowIds);
        }

        return $query->paginate($perPage)->withQueryString();
    }

    public function linkedPeople(int $listId): array
    {
        return $this->rowsOf($listId)->whereNotNull('person_id')->toBase()
            ->pluck('person_id', 'id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    // idx_saved_list_rows_list, forced: «id > ?» lets MySQL cross it with the primary key, and then it sorts every row of the list again.
    public function rowsInChunks(int $listId): iterable
    {
        $after = 0;
        do {
            $rows = $this->rowsOf($listId)->forceIndex(self::ROWS_INDEX)
                ->with('person')
                ->where('id', '>', $after)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->get();
            if ($rows->isEmpty()) {
                return;
            }

            yield $rows;
            $after = (int) $rows->last()->getKey();
        } while ($rows->count() === self::CHUNK);
    }

    public function findRow(int $listId, int $rowId): SavedListRow
    {
        return $this->rowsOf($listId)->with('person')->findOrFail($rowId);
    }

    public function lockRow(int $listId, int $rowId): SavedListRow
    {
        return $this->rowsOf($listId)->lockForUpdate()->findOrFail($rowId);
    }

    public function updateRow(SavedListRow $row, array $values): void
    {
        $row->update($values);
    }

    public function deleteRow(SavedListRow $row): void
    {
        $row->delete();
    }

    public function rename(SavedList $list, string $name, string $key): void
    {
        $list->update(['name' => $name, 'name_key' => $key]);
    }

    public function delete(SavedList $list): void
    {
        $list->delete();
    }

    public function rowsWaiting(int $listId, SavedListWaitReason $reason): Collection
    {
        return $this->rowsOf($listId)->where('wait_reason', $reason->value)->orderBy('id')->get();
    }

    public function differingRows(int $listId): Collection
    {
        return $this->rowsOf($listId)->whereNotNull('diff_fields')->orderBy('id')->get();
    }

    public function tieRows(array $rowIds, array $values): void
    {
        if (array_key_exists('diff_fields', $values)) {
            $values['diff_fields'] = $this->encode($values['diff_fields']);
        }

        foreach (array_chunk($rowIds, self::CHUNK) as $chunk) {
            SavedListRow::query()->whereIn('id', $chunk)->whereNotNull('wait_reason')->update($values);
        }
    }

    public function setDifferences(array $rowIds, ?array $fields): void
    {
        foreach (array_chunk($rowIds, self::CHUNK) as $chunk) {
            // A row that another user settled or unlinked meanwhile stays as they left it.
            SavedListRow::query()->whereIn('id', $chunk)->whereNotNull('person_id')->whereNotNull('diff_fields')
                ->update(['diff_fields' => $this->encode($fields)]);
        }
    }

    public function clearDifferences(int $listId): int
    {
        return $this->rowsOf($listId)->whereNotNull('diff_fields')->update(['diff_fields' => null]);
    }

    public function livePeople(array $ids): array
    {
        $people = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach (Person::query()->whereIn('id', $chunk)->get(self::COMPARED_COLUMNS) as $person) {
                $people[(int) $person->getKey()] = $person;
            }
        }

        return $people;
    }

    public function nationalIdHolders(array $nationalIds): array
    {
        $holders = [];
        foreach (array_chunk($nationalIds, self::CHUNK) as $chunk) {
            $holders += Person::withTrashed()->toBase()->whereIn('national_id', $chunk)->pluck('id', 'national_id')->all();
        }

        return array_map(intval(...), $holders);
    }

    public function deletedSearchNames(array $keys): array
    {
        $found = [];
        foreach (array_chunk($keys, self::CHUNK) as $chunk) {
            // The exact expression is what lets the functional index serve the read: only deleted people are looked at.
            $names = Person::withTrashed()->toBase()
                ->whereRaw('(deleted_at IS NOT NULL) = 1')
                ->whereIn('search_name', $chunk)
                ->pluck('search_name');
            $found += array_fill_keys($names->all(), true);
        }

        return $found;
    }

    public function phonesOf(array $personIds): array
    {
        $phones = [];
        foreach ($this->peopleByIds($personIds, ['id', 'phone_primary', 'phone_secondary']) as $person) {
            $stored = array_values(array_filter([$person->phone_primary, $person->phone_secondary]));
            if ($stored !== []) {
                $phones[(int) $person->id] = array_map(strval(...), $stored);
            }
        }

        return $phones;
    }

    public function activePersonIds(array $ids): array
    {
        $active = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            array_push($active, ...Person::query()->whereIn('id', $chunk)->toBase()->pluck('id')->all());
        }

        return array_map(intval(...), $active);
    }

    public function personCards(array $ids): array
    {
        $cards = [];
        foreach ($this->peopleByIds($ids, self::CARD_COLUMNS) as $person) {
            $cards[(int) $person->id] = [
                'id' => (int) $person->id,
                'full_name' => (string) $person->full_name,
                'national_id' => $person->national_id,
                'national_id_raw' => $person->national_id_raw,
                'birth_date' => $person->birth_date,
                'phone_primary' => $person->phone_primary,
                'governorate_id' => $person->governorate_id === null ? null : (int) $person->governorate_id,
                'deleted_at' => $person->deleted_at,
            ];
        }

        return $cards;
    }

    public function orgTaskIds(array $normalized): array
    {
        $ids = [];
        foreach (array_chunk($normalized, self::CHUNK) as $chunk) {
            $tasks = OrgTask::query()->toBase()->whereIn('name_normalized', $chunk)->pluck('id', 'name_normalized')->all();
            $unnamed = array_values(array_diff($chunk, array_keys($tasks)));
            $ids += $tasks + $this->orgTaskAliases($unnamed);
        }

        return array_map(intval(...), $ids);
    }

    /**
     * @param  list<string>  $normalized
     * @return array<string, int>
     */
    private function orgTaskAliases(array $normalized): array
    {
        if ($normalized === []) {
            return [];
        }

        return LookupAlias::query()->toBase()
            ->where('type', LookupType::OrgTask->value)
            ->where('scope_id', 0)
            ->whereIn('alias_normalized', $normalized)
            ->pluck('target_id', 'alias_normalized')
            ->all();
    }

    /**
     * Soft-deleted people included; one statement per chunk and none for an empty list.
     *
     * @param  list<int>  $ids
     * @param  list<string>  $columns
     * @return list<stdClass>
     */
    private function peopleByIds(array $ids, array $columns): array
    {
        $people = [];
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            array_push($people, ...Person::withTrashed()->toBase()->select($columns)->whereIn('id', $chunk)->get()->all());
        }

        return $people;
    }

    /** @return Builder<SavedListRow> */
    private function rowsOf(int $listId): Builder
    {
        return SavedListRow::query()->where('saved_list_id', $listId);
    }

    /**
     * Nine digits are an ID; anything else is words that must all be in the name.
     *
     * @param  Builder<SavedListRow>  $query
     */
    private function whereSearch(Builder $query, string $search): void
    {
        if (preg_match('/^\d{9}$/', $search) === 1) {
            $query->where('national_id', $search);

            return;
        }

        foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            NameSearchTerms::whereLikeWord($query, $word, ['search_name']);
        }
    }

    /** @param  Builder<SavedListRow>  $query */
    private function whereStatus(Builder $query, ?string $status): void
    {
        $missing = SavedListWaitReason::NotInStructure->value;

        match ($status) {
            'ok' => $query->whereNotNull('person_id')->whereNull('diff_fields'),
            'differs' => $query->whereNotNull('person_id')->whereNotNull('diff_fields'),
            'missing' => $query->where('wait_reason', $missing),
            'choose' => $query->whereNotNull('wait_reason')->where('wait_reason', '<>', $missing),
            default => null,
        };
    }

    /** The counts of the statuses, as whereStatus() filters them. */
    private function withStatusCounts(QueryBuilder $query): QueryBuilder
    {
        $missing = SavedListWaitReason::NotInStructure->value;

        return $query->selectRaw('COUNT(*) as total, COUNT(DISTINCT person_id) as people')
            ->selectRaw('SUM(person_id IS NOT NULL AND diff_fields IS NULL) as ok')
            ->selectRaw('SUM(person_id IS NOT NULL AND diff_fields IS NOT NULL) as differs')
            ->selectRaw('SUM(wait_reason <=> ?) as missing', [$missing])
            ->selectRaw('SUM(wait_reason IS NOT NULL AND wait_reason <> ?) as choose', [$missing]);
    }

    /** @param  list<string>|null  $value */
    private function encode(?array $value): ?string
    {
        return $value === null || $value === [] ? null : json_encode($value, JSON_THROW_ON_ERROR);
    }

    /**
     * One grouped read for the lists of the page, instead of three subqueries for each.
     *
     * @param  array<int, SavedList>  $lists
     */
    private function attachCounts(array $lists): void
    {
        $counts = $this->withStatusCounts(SavedListRow::query()->toBase()->select('saved_list_id'))
            ->whereIn('saved_list_id', array_map(fn (SavedList $list): int => (int) $list->getKey(), $lists))
            ->groupBy('saved_list_id')
            ->get()
            ->keyBy('saved_list_id');

        foreach ($lists as $list) {
            $count = $counts->get($list->getKey());
            $list->rows_count = (int) ($count->total ?? 0);
            $list->differs_count = (int) ($count->differs ?? 0);
            $list->missing_count = (int) ($count->missing ?? 0);
            $list->choose_count = (int) ($count->choose ?? 0);
            $list->people_count = (int) ($count->people ?? 0);
        }
    }
}
