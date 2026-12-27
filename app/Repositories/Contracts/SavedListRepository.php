<?php

namespace App\Repositories\Contracts;

use App\Models\SavedList;
use App\Models\SavedListFile;
use App\Models\SavedListRow;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * The saved lists and the reads their matching needs. Every method is set-based: none is called per row of a file.
 * In the counts, «linked» is a row tied to a person that the list did not add, «added» one that it did and «waiting»
 * one without a person, so rows = linked + added + waiting.
 */
interface SavedListRepository
{
    /**
     * Newest first (by id), each with `creator` and with rows_count, waiting_count and people_count (distinct people).
     *
     * @return LengthAwarePaginator<int, SavedList>
     */
    public function paginate(int $perPage): LengthAwarePaginator;

    /**
     * With `creator` and `files`.
     *
     * @throws ModelNotFoundException<SavedList>
     */
    public function find(int $id): SavedList;

    public function nameTaken(string $key, ?int $exceptId = null): bool;

    /** With `savedList`; null when this worksheet of this file was never saved. */
    public function fileOf(string $sha256, int $sheetIndex): ?SavedListFile;

    /** @param  array<string, mixed>  $attributes  name, name_key, kind, created_by */
    public function create(array $attributes): SavedList;

    /** @param  array<string, mixed>  $attributes  the columns of saved_list_files but saved_list_id */
    public function addFile(SavedList $list, array $attributes): SavedListFile;

    /**
     * Written in chunks of 500, in the order given, with the timestamps. Every row holds the same keys: the columns of
     * saved_list_rows but id and the timestamps; cut_fields is a list or null and is encoded here.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function insertRows(array $rows): void;

    /** @return array{rows: int, linked: int, added: int, waiting: int, people: int} people = distinct persons */
    public function counts(int $listId): array;

    /**
     * The rows in the order they were saved (by id), each with `person` (deleted people included).
     *
     * @param  string|null  $q  nine digits match national_id, else every word must be in search_name
     * @param  'linked'|'waiting'|'added'|null  $status  as in the counts
     * @param  list<int>|null  $onlyRowIds  null = no restriction, an empty list = no row
     * @return LengthAwarePaginator<int, SavedListRow>
     */
    public function paginateRows(int $listId, ?string $q, ?string $status, ?array $onlyRowIds, int $perPage): LengthAwarePaginator;

    /** @return array<int, int> row id => person id, of the rows that have a person */
    public function linkedPeople(int $listId): array;

    /**
     * Every row of the list in the order it was saved, 500 at a time, each with `person` (deleted people included).
     *
     * @return iterable<Collection<int, SavedListRow>>
     */
    public function rowsInChunks(int $listId): iterable;

    /**
     * With `person` (deleted people included).
     *
     * @throws ModelNotFoundException<SavedListRow> also for a row of another list
     */
    public function findRow(int $listId, int $rowId): SavedListRow;

    /**
     * findRow() without the relation, locked for update: call it inside a transaction.
     *
     * @throws ModelNotFoundException<SavedListRow>
     */
    public function lockRow(int $listId, int $rowId): SavedListRow;

    /** @param  array<string, mixed>  $values */
    public function updateRow(SavedListRow $row, array $values): void;

    public function deleteRow(SavedListRow $row): void;

    public function rename(SavedList $list, string $name, string $key): void;

    /** The list with its files and rows; no person is touched. */
    public function delete(SavedList $list): void;

    /**
     * The rows of the martyrs lists that are tied to the person. `name` is the name of the list, `event_date` Y-m-d.
     *
     * @return list<array{list_id: int, row_id: int, name: string, event_date: string|null}>
     */
    public function martyrdomRows(int $personId): array;

    /**
     * Which of these normalised names a soft-deleted person has as search_name.
     *
     * @param  list<string>  $keys
     * @return array<string, true> the names that were found, as keys
     */
    public function deletedSearchNames(array $keys): array;

    /**
     * @param  list<int>  $personIds
     * @return array<int, list<string>> person id => the stored phones; no entry for a person without a phone
     */
    public function phonesOf(array $personIds): array;

    /**
     * @param  list<int>  $ids
     * @return list<int> those of the ids that are people who are not deleted
     */
    public function activePersonIds(array $ids): array;

    /**
     * Soft-deleted people included. birth_date is Y-m-d.
     *
     * @param  list<int>  $ids
     * @return array<int, array{id: int, full_name: string, national_id: string|null, national_id_raw: string|null, birth_date: string|null, phone_primary: string|null, governorate_id: int|null, deleted_at: string|null}>
     */
    public function personCards(array $ids): array;

    /**
     * A task by its normalised name, else by a normalised alias of the type org_task. Nothing is created.
     *
     * @param  list<string>  $normalized
     * @return array<string, int> the text => the task id; no entry for an unknown text
     */
    public function orgTaskIds(array $normalized): array;
}
