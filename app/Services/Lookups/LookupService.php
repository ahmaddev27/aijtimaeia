<?php

namespace App\Services\Lookups;

use App\Enums\AuditLogName;
use App\Enums\LookupType;
use App\Repositories\Contracts\LookupRepository;
use App\Services\Audit\AuditLogger;
use App\Support\ArabicNormalizer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LookupService
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly LookupRepository $lookups,
        private readonly LookupChangeNotifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    /** @return LengthAwarePaginator<int, Model> */
    public function page(LookupType $type, ?string $search): LengthAwarePaginator
    {
        return $this->lookups->paginate($type, $search, self::PER_PAGE);
    }

    /** @return Collection<int, Model> */
    public function parentOptions(LookupType $type): Collection
    {
        $parent = $type->parent();

        return $parent === null ? collect() : $this->lookups->options($parent);
    }

    /**
     * Everything the lookups screen shows: the page of rows, the dropdown parents and the tab list.
     *
     * @return array<string, mixed>
     */
    public function indexData(LookupType $type, ?string $search): array
    {
        $page = $this->page($type, $search);
        $parentColumn = $type->parentColumn();

        return [
            'type' => $type->value,
            'types' => self::typeTabs(),
            'search' => $search ?? '',
            'rows' => $page->getCollection()->map(fn (Model $row): array => [
                'id' => $row->getKey(),
                'name' => $row->getAttribute('name'),
                'is_active' => (bool) $row->getAttribute('is_active'),
                'parent_id' => $parentColumn === null ? null : $row->getAttribute($parentColumn),
            ])->all(),
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'parents' => $this->parentOptions($type)->map(fn (Model $row): array => ['id' => $row->getKey(), 'name' => $row->getAttribute('name')])->values()->all(),
            'parentLabel' => $type->parent()?->singularLabel(),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    public static function typeTabs(): array
    {
        return array_map(fn (LookupType $type): array => ['value' => $type->value, 'label' => $type->label()], LookupType::cases());
    }

    public function nameTaken(LookupType $type, string $name, ?int $parentId, ?int $exceptId = null): bool
    {
        return $this->lookups->nameTaken($type, ArabicNormalizer::forSearch($name), $parentId, $exceptId);
    }

    public function parentIdOf(LookupType $type, int $id): ?int
    {
        $column = $type->parentColumn();
        $row = $column === null ? null : $this->lookups->find($type, $id);

        return $row === null ? null : (int) $row->getAttribute((string) $column);
    }

    /** @param array{name: string, is_active?: bool, parent_id?: int|null} $data */
    public function create(LookupType $type, array $data): Model
    {
        return DB::transaction(function () use ($type, $data): Model {
            $row = $this->lookups->create($type, $this->attributes($type, $data));
            $this->audit->created(AuditLogName::Lookup, $row, $this->auditFields($type, $row));
            $this->notifier->changed();

            return $row;
        });
    }

    /** @param array{name: string, is_active?: bool} $data */
    public function update(LookupType $type, int $id, array $data): Model
    {
        return DB::transaction(function () use ($type, $id, $data): Model {
            $row = $this->lockedRow($type, $id);
            $old = $this->auditFields($type, $row);
            $this->ensureDeactivatable($type, $row, $data);
            $this->lookups->update($row, array_intersect_key($data, ['name' => 1, 'is_active' => 1]));
            $this->audit->updated(AuditLogName::Lookup, $row, $old, $this->auditFields($type, $row));
            $this->notifier->changed();

            return $row;
        });
    }

    public function delete(LookupType $type, int $id): void
    {
        DB::transaction(function () use ($type, $id): void {
            $row = $this->lockedRow($type, $id);
            $this->ensureDeletable($type, $row);
            $this->lookups->delete($type, $row);
            $this->audit->deleted(AuditLogName::Lookup, $row);
            $this->notifier->changed();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(LookupType $type, array $data): array
    {
        $parentColumn = $type->parentColumn();
        $attributes = ['name' => $data['name'], 'is_active' => $data['is_active'] ?? true];

        return $parentColumn === null ? $attributes : $attributes + [$parentColumn => $data['parent_id'] ?? null];
    }

    /** @return array<string, mixed> */
    private function auditFields(LookupType $type, Model $row): array
    {
        $fields = ['type' => $type->value, 'name' => $row->getAttribute('name'), 'is_active' => (bool) $row->getAttribute('is_active')];
        $column = $type->parentColumn();

        return $column === null ? $fields : $fields + [$column => $row->getAttribute($column)];
    }

    private function lockedRow(LookupType $type, int $id): Model
    {
        return $this->lookups->findForUpdate($type, $id)
            ?? throw (new ModelNotFoundException)->setModel($type->modelClass(), [$id]);
    }

    /**
     * A governorate with an active portal account stays active: the accounts screen lists active governorates only,
     * so deactivating it would hide an account that can still sign in and send.
     *
     * @param  array<string, mixed>  $data
     */
    private function ensureDeactivatable(LookupType $type, Model $row, array $data): void
    {
        $deactivating = (bool) $row->getAttribute('is_active') && array_key_exists('is_active', $data) && ! $data['is_active'];

        $deactivating && $this->lookups->hasActiveAccount($type, (int) $row->getKey()) && throw ValidationException::withMessages([
            'lookup' => __('lookups.errors.has_active_account'),
        ]);
    }

    private function ensureDeletable(LookupType $type, Model $row): void
    {
        $id = (int) $row->getKey();

        $this->lookups->usedByAccounts($type, $id) && throw ValidationException::withMessages([
            'lookup' => __('lookups.errors.has_accounts'),
        ]);

        $blocked = $this->lookups->usedByPersons($type, $id)
            || $this->lookups->usedByRoles($type, $id)
            || $this->lookups->usedByRecords($type, $id)
            || $this->lookups->hasChildren($type, $id);

        $blocked && throw ValidationException::withMessages([
            'lookup' => __('lookups.errors.in_use', ['type' => $type->singularLabel()]),
        ]);
    }
}
