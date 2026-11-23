<?php

namespace App\Services\Lookups;

use App\Enums\AuditLogName;
use App\Enums\LookupType;
use App\Jobs\ApplyLookupAliasJob;
use App\Models\LookupAlias;
use App\Repositories\Contracts\LookupAliasRepository;
use App\Repositories\Contracts\LookupRepository;
use App\Services\Audit\AuditLogger;
use App\Support\ArabicNormalizer;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LookupAliasService
{
    public const PER_PAGE = 50;

    private const RESULT_KEY = 'lookup_alias_result:';

    public function __construct(
        private readonly LookupAliasRepository $aliases,
        private readonly LookupRepository $lookups,
        private readonly LookupChangeNotifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    /** @return LengthAwarePaginator<int, LookupAlias> */
    public function page(LookupType $type, ?string $search): LengthAwarePaginator
    {
        return $this->aliases->paginate($type, $search, self::PER_PAGE);
    }

    /**
     * Everything the aliases screen shows. Names come from two option lists, not from joins.
     *
     * @return array<string, mixed>
     */
    public function indexData(LookupType $type, ?string $search): array
    {
        $page = $this->page($type, $search);
        $ids = $page->getCollection()->pluck('id')->map(fn ($id): int => (int) $id)->all();

        return [
            'type' => $type->value,
            'types' => LookupService::typeTabs(),
            'search' => $search ?? '',
            'rows' => $page->getCollection()->map(fn (LookupAlias $alias): array => [
                'id' => $alias->id, 'alias' => $alias->alias, 'scope_id' => $alias->scope_id, 'target_id' => $alias->target_id,
            ])->all(),
            'pagination' => ['current' => $page->currentPage(), 'last' => $page->lastPage(), 'total' => $page->total()],
            'targets' => $this->options($type),
            'scopes' => $type->parent() === null ? [] : $this->options($type->parent()),
            'scopeLabel' => $type->parent()?->singularLabel(),
            'results' => (object) $this->lastResults($ids),
        ];
    }

    /** @return list<array{id: mixed, name: mixed}> */
    private function options(LookupType $type): array
    {
        return $this->lookups->options($type)->map(fn (Model $row): array => ['id' => $row->getKey(), 'name' => $row->getAttribute('name')])->values()->all();
    }

    /**
     * Validates the alias against the lookup tables (there is no foreign key on target_id), saves it, and applies
     * it to the existing people in the background once the transaction has committed.
     *
     * @param  array{type: string, scope_id: int, alias: string, target_id: int}  $data
     */
    public function create(array $data, ?int $userId): LookupAlias
    {
        $type = LookupType::from($data['type']);

        return DB::transaction(function () use ($type, $data, $userId): LookupAlias {
            $this->validate($type, $data['scope_id'], $data['alias'], $data['target_id']);
            $alias = $this->aliases->create([
                'type' => $type->value,
                'scope_id' => $data['scope_id'],
                'alias' => $data['alias'],
                'target_id' => $data['target_id'],
                'created_by' => $userId,
            ]);
            $this->audit->created(AuditLogName::Lookup, $alias, ['type' => $type->value, 'scope_id' => $alias->scope_id, 'alias' => $alias->alias, 'target_id' => $alias->target_id]);
            $this->notifier->changed();
            $this->queueApply($alias->id);

            return $alias;
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $alias = $this->find($id);
            $this->aliases->delete($alias);
            $this->audit->deleted(AuditLogName::Lookup, $alias);
            $this->notifier->changed();
        });
    }

    public function apply(int $id): void
    {
        $this->queueApply($this->find($id)->id);
    }

    /**
     * Counts left by the last run of the apply job for each alias (ids and numbers only).
     *
     * @param  list<int>  $ids
     * @return array<int, array{applied: int, finished_at: string}>
     */
    public function lastResults(array $ids): array
    {
        $results = [];

        foreach (Cache::many(array_map(fn (int $id): string => self::RESULT_KEY.$id, $ids)) as $key => $value) {
            $value === null || $results[(int) substr($key, strlen(self::RESULT_KEY))] = $value;
        }

        return $results;
    }

    public function rememberResult(int $aliasId, int $applied): void
    {
        Cache::put(self::RESULT_KEY.$aliasId, ['applied' => $applied, 'finished_at' => now()->toIso8601String()], now()->addDays(7));
    }

    public function aliasTaken(LookupType $type, int $scopeId, string $alias): bool
    {
        return $this->aliases->taken($type, $scopeId, ArabicNormalizer::forSearch($alias));
    }

    private function queueApply(int $aliasId): void
    {
        DB::afterCommit(fn () => ApplyLookupAliasJob::dispatch($aliasId));
    }

    private function find(int $id): LookupAlias
    {
        return $this->aliases->find($id) ?? throw (new ModelNotFoundException)->setModel(LookupAlias::class, [$id]);
    }

    private function validate(LookupType $type, int $scopeId, string $alias, int $targetId): void
    {
        ArabicNormalizer::forSearch($alias) === '' && $this->fail('alias', 'alias_empty');

        $this->validateScope($type, $scopeId);
        $target = $this->lookups->find($type, $targetId) ?? $this->fail('target_id', 'target_missing');
        $this->validateTargetInScope($type, $scopeId, $target);
        $this->aliasTaken($type, $scopeId, $alias) && $this->fail('alias', 'alias_taken');
    }

    private function validateScope(LookupType $type, int $scopeId): void
    {
        $scopeType = $type->parent();

        if ($scopeId === 0) {
            return;
        }

        ($scopeType === null || $this->lookups->find($scopeType, $scopeId) === null) && $this->fail('scope_id', 'scope_invalid');
    }

    private function validateTargetInScope(LookupType $type, int $scopeId, Model $target): void
    {
        $column = $type->parentColumn();

        ($scopeId !== 0 && $column !== null && (int) $target->getAttribute($column) !== $scopeId) && $this->fail('target_id', 'target_out_of_scope');
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __('lookups.messages.'.$message)]);
    }
}
