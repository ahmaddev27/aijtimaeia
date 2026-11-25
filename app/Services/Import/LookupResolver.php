<?php

namespace App\Services\Import;

use App\Support\ArabicNormalizer;
use Illuminate\Support\Facades\DB;

/**
 * Resolves raw cell text to reference values using in-memory maps only (docs/DATA_MODEL.md 5.5):
 * scoped alias, global alias, name inside the parent, then a globally unique name.
 */
final class LookupResolver
{
    public const GOVERNORATE = 'governorate';

    public const SECTOR = 'sector';

    public const REGION = 'region';

    public const TASK = 'org_task';

    public const COMMITTEE = 'committee';

    public const TYPES = [self::GOVERNORATE, self::SECTOR, self::REGION, self::TASK, self::COMMITTEE];

    private const TABLES = [
        self::GOVERNORATE => 'governorates', self::SECTOR => 'sectors', self::REGION => 'regions',
        self::TASK => 'org_tasks', self::COMMITTEE => 'committees',
    ];

    private const PARENT_COLUMNS = [self::SECTOR => 'governorate_id', self::REGION => 'sector_id'];

    private const MAX_LENGTH = [
        self::GOVERNORATE => 100, self::SECTOR => 100, self::REGION => 150, self::TASK => 190, self::COMMITTEE => 150,
    ];

    /** @var array<string, array<int, array<string, int>>> type => parent id => normalized => id */
    private array $byName = [];

    /** @var array<string, array<string, int|null>> type => normalized => id, null when two parents share the name */
    private array $unique = [];

    /** @var array<string, array<int, array<string, int>>> type => scope id => alias => target id */
    private array $aliases = [];

    /** @var array<string, array<int, string>> */
    private array $names = [];

    /** @var array<string, array<int, int>> type => id => parent id */
    private array $parents = [];

    /** @var list<LookupDraft> */
    private array $created = [];

    /** @var array<string, array<string, AliasEntry>> "type|normalized governorate name" => normalized alias => entry */
    private array $fileAliases = [];

    /** @var array<int, string> governorate id => normalized name */
    private array $governorateKeys = [];

    private int $localApplied = 0;

    private int $nextTemp = -1;

    public static function normalize(?string $raw): string
    {
        return $raw === null ? '' : ArabicNormalizer::forSearch($raw);
    }

    public function load(): void
    {
        foreach (self::TYPES as $type) {
            $this->loadType($type);
        }

        foreach (DB::table('lookup_aliases')->select(['type', 'scope_id', 'alias_normalized', 'target_id'])->get() as $alias) {
            $this->aliases[$alias->type][(int) $alias->scope_id][$alias->alias_normalized] = (int) $alias->target_id;
        }
    }

    /**
     * Alias entries given by NAME (docs/DATA_MODEL.md 6.6). Their targets are looked up lazily against every value
     * known at that moment, including those created earlier in the same run; a later entry replaces an earlier one.
     *
     * @param  list<AliasEntry>  $entries
     */
    public function useAliasEntries(array $entries): void
    {
        foreach ($entries as $entry) {
            $this->fileAliases[$entry->type.'|'.$entry->scopeKey][$entry->aliasKey] = $entry;
        }
    }

    /** How many times an entry of the local alias file decided a value. */
    public function localAliasesApplied(): int
    {
        return $this->localApplied;
    }

    /**
     * The entries whose governorate and target exist with a real id now, ready for the lookup_aliases table.
     *
     * @return list<array{type: string, scope_id: int, alias: string, alias_normalized: string, target_id: int}>
     */
    public function persistableAliases(): array
    {
        $rows = [];

        foreach ($this->fileAliases as $entries) {
            foreach ($entries as $entry) {
                $row = $this->persistable($entry);
                $row === null || $rows[] = $row;
            }
        }

        return $rows;
    }

    /** @return array{type: string, scope_id: int, alias: string, alias_normalized: string, target_id: int}|null */
    private function persistable(AliasEntry $entry): ?array
    {
        $scopeId = $entry->scope === null ? 0 : ($this->byName[self::GOVERNORATE][0][$entry->scopeKey] ?? null);
        $targetId = $scopeId === null || $scopeId < 0 ? null : $this->targetOf($entry, $scopeId === 0 ? null : $scopeId);

        if ($targetId === null || $targetId < 0) {
            return null;
        }

        return [
            'type' => $entry->type, 'scope_id' => $scopeId, 'alias' => $entry->alias,
            'alias_normalized' => $entry->aliasKey, 'target_id' => $targetId,
        ];
    }

    private function loadType(string $type): void
    {
        $columns = ['id', 'name', 'name_normalized'];
        $parent = self::PARENT_COLUMNS[$type] ?? null;
        $parent === null || $columns[] = $parent;

        foreach (DB::table(self::TABLES[$type])->select($columns)->get() as $row) {
            $this->register($type, (int) $row->id, $row->name, $row->name_normalized, $parent === null ? null : (int) $row->{$parent});
        }
    }

    /** Steps 1 to 4 of the resolution order; `$scope` is the parent id, or null when the parent is unknown. */
    public function find(string $type, string $normalized, ?int $scope): ?int
    {
        if ($normalized === '') {
            return null;
        }

        $scoped = $scope === null ? null : ($this->aliases[$type][$scope][$normalized] ?? null);
        $global = $this->aliases[$type][0][$normalized] ?? null;
        $byName = $scope === null ? null : ($this->byName[$type][$scope][$normalized] ?? null);
        $unique = $scope === null ? ($this->unique[$type][$normalized] ?? null) : null;

        return $scoped ?? $global ?? $this->fileAlias($type, $normalized, $scope) ?? $byName ?? $unique;
    }

    /**
     * Sector inside its governorate: the normalised «raw + governorate name» as an exact name in that governorate.
     * Never looks at another governorate. `$raw` is the cell text.
     */
    public function findQualified(string $type, string $raw, ?int $scope): ?int
    {
        $governorate = $type === self::SECTOR && $scope !== null ? ($this->names[self::GOVERNORATE][$scope] ?? null) : null;
        $key = $governorate === null ? '' : self::normalize($raw.' '.$governorate);

        return $key === '' ? null : ($this->byName[$type][$scope][$key] ?? null);
    }

    /** Last resort inside one parent: names equal once a leading ال is ignored on each word; one candidate only. */
    public function findLoose(string $type, string $normalized, ?int $scope): ?int
    {
        if ($scope === null || $normalized === '' || ! isset(self::PARENT_COLUMNS[$type])) {
            return null;
        }

        $key = self::looseKey($normalized);
        $found = null;

        foreach ($this->byName[$type][$scope] ?? [] as $name => $id) {
            if (self::looseKey((string) $name) !== $key) {
                continue;
            }

            if ($found !== null) {
                return null;
            }

            $found = $id;
        }

        return $found;
    }

    private static function looseKey(string $normalized): string
    {
        return (string) preg_replace('/(^|\s)ال(?=\S)/u', '$1', $normalized);
    }

    private function fileAlias(string $type, string $normalized, ?int $scope): ?int
    {
        if ($this->fileAliases === []) {
            return null;
        }

        $governorate = $type === self::SECTOR && $scope !== null ? $this->governorateKey($scope) : null;
        $entry = ($governorate === null ? null : ($this->fileAliases[$type.'|'.$governorate][$normalized] ?? null))
            ?? ($this->fileAliases[$type.'|'][$normalized] ?? null);
        $id = $entry === null ? null : $this->targetOf($entry, $scope);

        $id !== null && $entry->local && $this->localApplied++;

        return $id;
    }

    private function governorateKey(int $id): ?string
    {
        $name = $this->names[self::GOVERNORATE][$id] ?? null;

        return $name === null ? null : ($this->governorateKeys[$id] ??= self::normalize($name));
    }

    /** The value an entry stands for, by name; a global entry of a child type needs a unique name when no parent is known. */
    private function targetOf(AliasEntry $entry, ?int $scope): ?int
    {
        if (! isset(self::PARENT_COLUMNS[$entry->type])) {
            return $this->byName[$entry->type][0][$entry->targetKey] ?? null;
        }

        $inParent = $scope === null ? null : ($this->byName[$entry->type][$scope][$entry->targetKey] ?? null);

        return $inParent ?? ($entry->scope === null ? ($this->unique[$entry->type][$entry->targetKey] ?? null) : null);
    }

    public function create(string $type, string $raw, ?int $parentId): int
    {
        $name = mb_substr(ArabicNormalizer::forDisplay($raw), 0, self::MAX_LENGTH[$type]);
        $normalized = mb_substr(self::normalize($raw), 0, self::MAX_LENGTH[$type]);
        $id = $this->nextTemp--;

        $this->register($type, $id, $name, $normalized, $parentId);
        $this->created[] = new LookupDraft($type, $id, $parentId, $name, $normalized);

        return $id;
    }

    public function name(string $type, ?int $id): ?string
    {
        return $id === null ? null : ($this->names[$type][$id] ?? null);
    }

    public function parentOf(string $type, ?int $id): ?int
    {
        return $id === null ? null : ($this->parents[$type][$id] ?? null);
    }

    /** @return list<LookupDraft> the values created since the last call, parents before children */
    public function takeCreated(): array
    {
        $created = $this->created;
        $this->created = [];

        return $created;
    }

    /**
     * @param  array<int, int>  $map  temporary id => real id, after the writer has inserted them
     * @param  list<LookupDraft>  $drafts
     */
    public function remap(array $map, array $drafts): void
    {
        foreach ($drafts as $draft) {
            $real = $map[$draft->tempId];
            $parent = $draft->parentId === null ? null : ($map[$draft->parentId] ?? $draft->parentId);

            unset($this->byName[$draft->type][$draft->parentId ?? 0][$draft->normalized]);
            $this->names[$draft->type][$real] = $this->names[$draft->type][$draft->tempId];
            unset($this->names[$draft->type][$draft->tempId], $this->parents[$draft->type][$draft->tempId]);
            $this->registerIds($draft->type, $real, $draft->normalized, $parent);

            if (($this->unique[$draft->type][$draft->normalized] ?? null) === $draft->tempId) {
                $this->unique[$draft->type][$draft->normalized] = $real;
            }
        }
    }

    private function register(string $type, int $id, string $name, string $normalized, ?int $parentId): void
    {
        $this->names[$type][$id] = $name;
        $this->registerIds($type, $id, $normalized, $parentId);

        if (isset(self::PARENT_COLUMNS[$type])) {
            $this->noteUnique($type, $normalized, $id, $parentId);
        }
    }

    private function registerIds(string $type, int $id, string $normalized, ?int $parentId): void
    {
        $this->byName[$type][$parentId ?? 0][$normalized] = $id;

        if ($parentId !== null) {
            $this->parents[$type][$id] = $parentId;
        }
    }

    private function noteUnique(string $type, string $normalized, int $id, ?int $parentId): void
    {
        $known = array_key_exists($normalized, $this->unique[$type] ?? []);
        $sameParent = $known && $this->parentOf($type, $this->unique[$type][$normalized]) === $parentId;

        $this->unique[$type][$normalized] = $known && ! $sameParent ? null : $id;
    }
}
