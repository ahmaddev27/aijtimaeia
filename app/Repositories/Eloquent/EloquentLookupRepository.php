<?php

namespace App\Repositories\Eloquent;

use App\Enums\AccountType;
use App\Enums\LookupType;
use App\Models\LookupAlias;
use App\Models\User;
use App\Repositories\Contracts\LookupRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EloquentLookupRepository implements LookupRepository
{
    /** Every table that holds a `governorate_id` foreign key to a governorate (sectors and accounts have their own checks). */
    public const GOVERNORATE_REFERENCES = [
        'case_studies',
        'governorate_budget_entries',
        'governorate_intake_quotas',
        'intake_tickets',
        'member_requests',
        'governorate_letters',
        'external_persons',
        'external_cases',
        'external_case_batches',
        'correspondences',
        'intake_ticket_batches',
        'martyrs',
    ];

    /** The columns besides `governorate_id` that point at a governorate. */
    private const OTHER_GOVERNORATE_COLUMNS = [['martyrs', 'before_governorate_id'], ['martyrs', 'family_governorate_id']];

    public function paginate(LookupType $type, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->query($type)
            ->select($this->columns($type))
            ->when($search !== null && $search !== '', fn (Builder $query) => $query->where('name', 'like', '%'.addcslashes((string) $search, '\\%_').'%'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function options(LookupType $type): Collection
    {
        return $this->query($type)->select($this->columns($type))->orderBy('name')->orderBy('id')->get();
    }

    public function find(LookupType $type, int $id): ?Model
    {
        return $this->query($type)->select($this->columns($type))->find($id);
    }

    public function findForUpdate(LookupType $type, int $id): ?Model
    {
        return $this->query($type)->select($this->columns($type))->lockForUpdate()->find($id);
    }

    public function create(LookupType $type, array $attributes): Model
    {
        return $this->query($type)->create($attributes);
    }

    public function update(Model $row, array $attributes): Model
    {
        $row->update($attributes);

        return $row;
    }

    public function delete(LookupType $type, Model $row): void
    {
        $this->deleteAliasesOf($type, (int) $row->getKey());
        $row->delete();
    }

    public function nameTaken(LookupType $type, string $normalizedName, ?int $parentId, ?int $exceptId): bool
    {
        $parentColumn = $type->parentColumn();

        return $this->query($type)
            ->where('name_normalized', $normalizedName)
            ->when($parentColumn !== null, fn (Builder $query) => $query->where((string) $parentColumn, $parentId))
            ->when($exceptId !== null, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->exists();
    }

    public function usedByPersons(LookupType $type, int $id): bool
    {
        $column = $type->personColumn();

        return $column !== null && DB::table('persons')->where($column, $id)->exists();
    }

    public function usedByRoles(LookupType $type, int $id): bool
    {
        $column = $type->roleColumn();

        return $column !== null && DB::table('person_roles')->where($column, $id)->exists();
    }

    public function hasChildren(LookupType $type, int $id): bool
    {
        $child = $type->child();

        return $child !== null && DB::table($child->table())->where((string) $child->parentColumn(), $id)->exists();
    }

    public function usedByRecords(LookupType $type, int $id): bool
    {
        if ($type !== LookupType::Governorate) {
            return false;
        }

        $columns = [
            ...array_map(fn (string $table): array => [$table, 'governorate_id'], self::GOVERNORATE_REFERENCES),
            ...self::OTHER_GOVERNORATE_COLUMNS,
        ];
        $checks = array_map(fn (array $pair): string => "EXISTS (SELECT 1 FROM `{$pair[0]}` WHERE `{$pair[1]}` = ?)", $columns);
        $row = DB::selectOne('SELECT ('.implode(' OR ', $checks).') AS used', array_fill(0, count($checks), $id));

        return (bool) ($row->used ?? false);
    }

    public function hasActiveAccount(LookupType $type, int $id): bool
    {
        return $type === LookupType::Governorate
            && User::query()->where('governorate_id', $id)->where('account_type', AccountType::Governorate)->where('is_active', true)->exists();
    }

    public function usedByAccounts(LookupType $type, int $id): bool
    {
        return $type === LookupType::Governorate && User::query()->where('governorate_id', $id)->exists();
    }

    /** Aliases that point at the value, or are scoped to it, have no meaning once it is gone. */
    private function deleteAliasesOf(LookupType $type, int $id): void
    {
        LookupAlias::query()->where('type', $type->value)->where('target_id', $id)->delete();

        $child = $type->child();
        $child === null || LookupAlias::query()->where('type', $child->value)->where('scope_id', $id)->delete();
    }

    /** @return Builder<Model> */
    private function query(LookupType $type): Builder
    {
        return $type->modelClass()::query();
    }

    /** @return list<string> */
    private function columns(LookupType $type): array
    {
        return array_values(array_filter(['id', $type->parentColumn(), 'name', 'name_normalized', 'is_active']));
    }
}
