<?php

namespace Database\Seeders;

use App\Services\Import\LookupResolver;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Seeds the alternative spellings of reference values from database/seeders/data/lookup_aliases.php
 * (docs/DATA_MODEL.md 6.6). Reference names only, never personal data. An entry whose target or scope does not
 * exist yet is skipped, so the seeder is safe on an empty database and can run again before every import.
 */
class LookupAliasSeeder extends Seeder
{
    private const TABLES = [
        LookupResolver::GOVERNORATE => 'governorates', LookupResolver::SECTOR => 'sectors', LookupResolver::REGION => 'regions',
        LookupResolver::TASK => 'org_tasks', LookupResolver::COMMITTEE => 'committees',
    ];

    private const PARENT_COLUMNS = [LookupResolver::SECTOR => 'governorate_id', LookupResolver::REGION => 'sector_id'];

    public function run(): void
    {
        foreach ($this->entries() as $entry) {
            $this->seed($entry);
        }
    }

    /** @return list<array{type: string, scope: ?string, alias: string, target: string}> */
    private function entries(): array
    {
        return require database_path('seeders/data/lookup_aliases.php');
    }

    /** @param  array{type: string, scope: ?string, alias: string, target: string}  $entry */
    private function seed(array $entry): void
    {
        $scopeId = $entry['scope'] === null ? 0 : $this->idOf(LookupResolver::GOVERNORATE, $entry['scope'], null);
        $targetId = $scopeId === null ? null : $this->idOf($entry['type'], $entry['target'], $scopeId === 0 ? null : $scopeId);

        if ($targetId === null) {
            return;
        }

        $now = now();
        DB::table('lookup_aliases')->upsert([[
            'type' => $entry['type'], 'scope_id' => $scopeId, 'alias' => $entry['alias'],
            'alias_normalized' => LookupResolver::normalize($entry['alias']), 'target_id' => $targetId,
            'created_at' => $now, 'updated_at' => $now,
        ]], ['type', 'scope_id', 'alias_normalized'], ['alias', 'target_id', 'updated_at']);
    }

    private function idOf(string $type, string $name, ?int $parentId): ?int
    {
        $query = DB::table(self::TABLES[$type])->where('name_normalized', LookupResolver::normalize($name));
        $column = self::PARENT_COLUMNS[$type] ?? null;

        if ($column !== null && $parentId !== null) {
            $query->where($column, $parentId);
        }

        $id = $query->value('id');

        return $id === null ? null : (int) $id;
    }
}
