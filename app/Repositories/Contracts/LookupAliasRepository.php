<?php

namespace App\Repositories\Contracts;

use App\Enums\LookupType;
use App\Models\LookupAlias;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

interface LookupAliasRepository
{
    /** @return LengthAwarePaginator<int, LookupAlias> */
    public function paginate(LookupType $type, ?string $search, int $perPage): LengthAwarePaginator;

    public function find(int $id): ?LookupAlias;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): LookupAlias;

    public function delete(LookupAlias $alias): void;

    public function taken(LookupType $type, int $scopeId, string $normalizedAlias): bool;
}
