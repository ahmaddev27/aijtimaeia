<?php

namespace App\Repositories\Eloquent;

use App\Enums\LookupType;
use App\Enums\SavedListKind;
use App\Enums\SavedListLinkSource;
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
use stdClass;

final class EloquentSavedListRepository implements SavedListRepository
{
    private const CHUNK = 500;

    private const ROWS_INDEX = 'idx_saved_list_rows_list';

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
                'cut_fields' => $row['cut_fields'] === null ? null : json_encode($row['cut_fields'], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }
    }

    public function counts(int $listId): array
    {
        $added = SavedListLinkSource::Added->value;
        $counts = $this->rowsOf($listId)->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(person_id IS NOT NULL AND link_source <> ?) as linked', [$added])
            ->selectRaw('SUM(link_source <=> ?) as added', [$added])
            ->selectRaw('SUM(person_id IS NULL) as waiting')
            ->selectRaw('COUNT(DISTINCT person_id) as people')
            ->first();

        return [
            'rows' => (int) ($counts->total ?? 0),
            'linked' => (int) ($counts->linked ?? 0),
            'added' => (int) ($counts->added ?? 0),
            'waiting' => (int) ($counts->waiting ?? 0),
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

    public function martyrdomRows(int $personId): array
    {
        return array_values(SavedListRow::query()->toBase()
            ->join('saved_lists', 'saved_lists.id', '=', 'saved_list_rows.saved_list_id')
            ->where('saved_list_rows.person_id', $personId)
            ->where('saved_lists.kind', SavedListKind::Martyrs->value)
            ->orderBy('saved_list_rows.id')
            ->get(['saved_list_rows.saved_list_id', 'saved_list_rows.id', 'saved_lists.name', 'saved_list_rows.event_date'])
            ->map(fn (stdClass $row): array => [
                'list_id' => (int) $row->saved_list_id,
                'row_id' => (int) $row->id,
                'name' => (string) $row->name,
                'event_date' => $row->event_date === null ? null : (string) $row->event_date,
            ])->all());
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
        match ($status) {
            'linked' => $query->whereNotNull('person_id')->where('link_source', '<>', SavedListLinkSource::Added->value),
            'added' => $query->where('link_source', SavedListLinkSource::Added->value),
            'waiting' => $query->whereNotNull('wait_reason'),
            default => null,
        };
    }

    /**
     * One grouped read for the lists of the page, instead of three subqueries for each.
     *
     * @param  array<int, SavedList>  $lists
     */
    private function attachCounts(array $lists): void
    {
        $counts = SavedListRow::query()->toBase()
            ->select('saved_list_id')
            ->selectRaw('COUNT(*) as total, SUM(wait_reason IS NOT NULL) as waiting, COUNT(DISTINCT person_id) as people')
            ->whereIn('saved_list_id', array_map(fn (SavedList $list): int => (int) $list->getKey(), $lists))
            ->groupBy('saved_list_id')
            ->get()
            ->keyBy('saved_list_id');

        foreach ($lists as $list) {
            $count = $counts->get($list->getKey());
            $list->rows_count = (int) ($count->total ?? 0);
            $list->waiting_count = (int) ($count->waiting ?? 0);
            $list->people_count = (int) ($count->people ?? 0);
        }
    }
}
