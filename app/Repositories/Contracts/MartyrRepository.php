<?php

namespace App\Repositories\Contracts;

use App\Models\Martyr;
use App\Services\Martyrs\MartyrFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

interface MartyrRepository
{
    public function find(int $id): ?Martyr;

    /** With the spouses, the children and the three governorates loaded. */
    public function findWithDetails(int $id): ?Martyr;

    /** Re-reads the row under a lock, for a transaction that changes it. */
    public function lockById(int $id): ?Martyr;

    public function findByNationalId(string $nationalId): ?Martyr;

    /**
     * @param  list<string>  $nationalIds
     * @return list<string> those of them that are stored
     */
    public function existingNationalIds(array $nationalIds): array;

    /**
     * @param  list<string>  $searchNames
     * @return list<string> "search_name|governorate_id" (empty id for none) of every stored record with one of the names
     */
    public function existingNameKeys(array $searchNames): array;

    /** @return LengthAwarePaginator<int, Martyr> newest record first, with the governorate loaded */
    public function paginate(MartyrFilters $filters, int $perPage): LengthAwarePaginator;

    /** @return array<string, int> the number of records of every link status, zero included */
    public function countsByLinkStatus(): array;

    /** The records whose national id is missing, is not nine digits or fails its check digit. */
    public function countBadIds(): int;

    /** @return LazyCollection<int, Martyr> the filtered records read in chunks, with relatives and governorates */
    public function lazy(MartyrFilters $filters): LazyCollection;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): Martyr;

    /** @param array<string, mixed> $attributes */
    public function update(Martyr $martyr, array $attributes): void;

    /** @param list<array<string, mixed>> $relatives rows of `martyr_relatives` without the martyr id */
    public function replaceRelatives(Martyr $martyr, array $relatives): void;
}
