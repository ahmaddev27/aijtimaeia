<?php

namespace App\Repositories\Eloquent;

use App\Enums\LookupType;
use App\Models\LookupAlias;
use App\Repositories\Contracts\LookupAliasRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class EloquentLookupAliasRepository implements LookupAliasRepository
{
    private const COLUMNS = ['id', 'type', 'scope_id', 'alias', 'alias_normalized', 'target_id'];

    public function paginate(LookupType $type, ?string $search, int $perPage): LengthAwarePaginator
    {
        return LookupAlias::query()
            ->select(self::COLUMNS)
            ->where('type', $type->value)
            ->when($search !== null && $search !== '', fn (Builder $query) => $query->where('alias', 'like', '%'.addcslashes((string) $search, '\\%_').'%'))
            ->orderBy('alias')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function find(int $id): ?LookupAlias
    {
        return LookupAlias::query()->select(self::COLUMNS)->find($id);
    }

    public function create(array $attributes): LookupAlias
    {
        return LookupAlias::query()->create($attributes);
    }

    public function delete(LookupAlias $alias): void
    {
        $alias->delete();
    }

    public function taken(LookupType $type, int $scopeId, string $normalizedAlias): bool
    {
        return LookupAlias::query()
            ->where('type', $type->value)
            ->where('scope_id', $scopeId)
            ->where('alias_normalized', $normalizedAlias)
            ->exists();
    }
}
