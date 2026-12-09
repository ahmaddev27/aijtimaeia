<?php

namespace Database\Seeders\Performance;

use App\Support\ArabicNormalizer;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Seeds governorates (real names, functional data) and fake sectors, regions, tasks and committees.
 * Idempotent: rows are upserted on their unique normalized name.
 */
final class LookupSeeder
{
    private const GOVERNORATES = ['شمال السهل', 'السهل', 'الوادي', 'بير سالم', 'الواحة'];

    private const SECTORS_PER_GOVERNORATE = 4;

    private const REGIONS_PER_SECTOR = 6;

    private const TASKS = 12;

    private const COMMITTEES = 6;

    public function seed(): LookupSet
    {
        $now = now();

        $this->upsert('governorates', $this->rows(self::GOVERNORATES, $now), ['name_normalized']);
        $governorates = $this->ids('governorates');

        $this->upsert('sectors', $this->childRows('governorate_id', $governorates, 'قاطع تجريبي', self::SECTORS_PER_GOVERNORATE, $now), ['governorate_id', 'name_normalized']);
        $sectors = $this->groupIds('sectors', 'governorate_id');

        $sectorIds = array_merge(...array_values($sectors));
        $this->upsert('regions', $this->childRows('sector_id', $sectorIds, 'منطقة تجريبية', self::REGIONS_PER_SECTOR, $now), ['sector_id', 'name_normalized']);

        $this->upsert('org_tasks', $this->rows($this->names('مهمة تجريبية', self::TASKS), $now), ['name_normalized']);
        $this->upsert('committees', $this->rows($this->names('لجنة تجريبية', self::COMMITTEES), $now), ['name_normalized']);

        return new LookupSet(
            $governorates,
            $sectors,
            $this->groupIds('regions', 'sector_id'),
            $this->ids('org_tasks'),
            $this->ids('committees'),
        );
    }

    /**
     * @param  list<int>  $parentIds
     * @return list<array<string, mixed>>
     */
    private function childRows(string $parentColumn, array $parentIds, string $prefix, int $perParent, DateTimeInterface $now): array
    {
        $rows = [];
        foreach ($parentIds as $parentId) {
            foreach ($this->names("{$prefix} {$parentId}-", $perParent) as $name) {
                $rows[] = [$parentColumn => $parentId] + $this->row($name, $now);
            }
        }

        return $rows;
    }

    /** @return list<string> */
    private function names(string $prefix, int $count): array
    {
        return array_map(fn (int $i) => $prefix.($prefix[-1] === '-' ? '' : ' ').$i, range(1, $count));
    }

    /**
     * @param  list<string>  $names
     * @return list<array<string, mixed>>
     */
    private function rows(array $names, DateTimeInterface $now): array
    {
        return array_map(fn (string $name) => $this->row($name, $now), $names);
    }

    /** @return array<string, mixed> */
    private function row(string $name, DateTimeInterface $now): array
    {
        return [
            'name' => $name,
            'name_normalized' => ArabicNormalizer::forSearch($name),
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $unique
     */
    private function upsert(string $table, array $rows, array $unique): void
    {
        DB::table($table)->upsert($rows, $unique, ['name', 'updated_at']);
    }

    /** @return list<int> */
    private function ids(string $table): array
    {
        return DB::table($table)->orderBy('id')->pluck('id')->map(intval(...))->all();
    }

    /** @return array<int, list<int>> */
    private function groupIds(string $table, string $parent): array
    {
        $grouped = [];
        foreach (DB::table($table)->orderBy('id')->get(['id', $parent]) as $row) {
            $grouped[(int) $row->{$parent}][] = (int) $row->id;
        }

        return $grouped;
    }
}
