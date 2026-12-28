<?php

namespace App\Repositories\Contracts;

use App\Models\CaseStudy;
use App\Models\CaseStudyImport;
use App\Models\Person;
use App\Services\Budgets\BudgetMonth;
use Illuminate\Support\Collection;

/** The queries of the case-study Excel import (issue #253): one query per kind for the whole file, never one per row. */
interface CaseStudyImportRepository
{
    /** The import of a file with this SHA-256, if the file was imported before. */
    public function findByHash(string $sha256): ?CaseStudyImport;

    public function create(?int $userId, string $sha256, int $rowsCount): CaseStudyImport;

    /**
     * The people who hold these normalized national ids, a soft-deleted one included.
     *
     * @param  list<string>  $nationalIds
     * @return Collection<int, Person>
     */
    public function personsByNationalIds(array $nationalIds): Collection;

    /**
     * The people added by hand with one of these ids, whose check digit is off: the id is kept only as it was typed.
     * A soft-deleted one is included.
     *
     * @param  list<string>  $ids  nine digits each
     * @return Collection<int, Person>
     */
    public function personsByUncheckedIds(array $ids): Collection;

    /**
     * The same people read again with a row lock, inside the import transaction; a soft-deleted one is included.
     *
     * @param  list<int>  $personIds
     * @return Collection<int, Person>
     */
    public function lockPersons(array $personIds): Collection;

    /**
     * How many live studies each person has: those waiting for a decision, and all the others.
     *
     * @param  list<int>  $personIds
     * @return array<int, array{pending: int, previous: int}> by person id; a person without studies has no entry
     */
    public function studyCountsByPerson(array $personIds): array;

    /**
     * The people who already have a live study in the month: a disbursed one by its payment day, a pending one by its
     * letter date. A deleted or a rejected study does not count.
     *
     * @param  list<int>  $personIds
     * @param  bool  $lock  read the committed rows and lock them (inside the import transaction)
     * @return list<int>
     */
    public function personsWithStudyIn(array $personIds, BudgetMonth $month, bool $lock = false): array;

    /**
     * Every alias of the lookup tables, read once for the whole file.
     *
     * @return list<array{type: string, scope_id: int, alias_normalized: string, target_id: int}>
     */
    public function lookupAliases(): array;

    /**
     * The two kinds of «جهة الصرف», read once for the whole file: the active funds and the active governorates.
     *
     * @return array{funds: array<int, string>, governorates: array<int, string>} id => name of each
     */
    public function activeBudgetSources(): array;

    /**
     * Inserts the studies in chunks, each row complete (the same keys in every row).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function insertStudies(array $rows): void;

    /**
     * The studies of one import in outgoing-number order, with the columns the audit entry records.
     *
     * @return Collection<int, CaseStudy>
     */
    public function studiesOfImport(int $importId): Collection;
}
