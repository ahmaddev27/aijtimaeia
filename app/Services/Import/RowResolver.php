<?php

namespace App\Services\Import;

use App\Enums\RoleSource;

/**
 * Turns the governorate, sector, region, task and committee text of a row into reference ids
 * (docs/DATA_MODEL.md 5.5 and 6.6). Only the main file, and for committees the leadership file, may create values.
 */
final class RowResolver
{
    public function __construct(
        private readonly LookupResolver $lookups,
        private readonly ImportReport $report,
    ) {}

    public function resolve(RowInput $input): ResolvedRow
    {
        $source = $input->row->source;
        $fields = $input->row->fields;
        $unresolved = [];
        $create = $source === RoleSource::Main;

        $governorate = $this->lookup(LookupResolver::GOVERNORATE, $fields['governorate'], 0, $create);
        [$sector, $governorate, $sectorMiss] = $this->sector($fields['sector'], $governorate, $create);
        [$region, $sector, $governorate] = $sectorMiss
            ? [null, null, $governorate]
            : $this->region($fields['region'], $sector, $governorate, $create);
        $task = $this->lookup(LookupResolver::TASK, $fields['task'], 0, $create);
        $committee = $this->lookup(LookupResolver::COMMITTEE, $fields['committee'], 0, $source === RoleSource::Leadership);

        $misses = [
            [LookupResolver::GOVERNORATE, $fields['governorate'], $governorate],
            [LookupResolver::SECTOR, $fields['sector'], $sector],
            [LookupResolver::REGION, $fields['region'], $region],
            [LookupResolver::TASK, $fields['task'], $task],
            [LookupResolver::COMMITTEE, $fields['committee'], $committee],
        ];

        foreach ($misses as [$type, $raw, $id]) {
            $id === null && is_string($raw) && $raw !== '' && $unresolved[] = [$type, $raw];
        }

        return new ResolvedRow($governorate, $sector, $region, $task, $committee, $unresolved);
    }

    /**
     * @return array{0: ?int, 1: ?int, 2: bool} sector, governorate (possibly taken from the sector), conflict
     */
    private function sector(?string $raw, ?int $governorate, bool $create): array
    {
        $sector = $this->lookup(LookupResolver::SECTOR, $raw, $governorate, $create);
        $parent = $this->lookups->parentOf(LookupResolver::SECTOR, $sector);

        if ($sector === null || $governorate === null || $parent === $governorate) {
            return [$sector, $governorate ?? $parent, false];
        }

        return [null, $governorate, true];
    }

    /**
     * @return array{0: ?int, 1: ?int, 2: ?int} region, sector, governorate (the last two may come from the region)
     */
    private function region(?string $raw, ?int $sector, ?int $governorate, bool $create): array
    {
        $region = $this->lookup(LookupResolver::REGION, $raw, $sector, $create);
        $parent = $this->lookups->parentOf(LookupResolver::REGION, $region);

        if ($region === null || $sector === null || $parent === $sector) {
            $sector ??= $parent;
            $governorate ??= $this->lookups->parentOf(LookupResolver::SECTOR, $sector);

            return [$region, $sector, $governorate];
        }

        return [null, $sector, $governorate];
    }

    /** A value needs its parent: a sector without a governorate, or a region without a sector, cannot be created. */
    private function lookup(string $type, ?string $raw, ?int $scope, bool $create): ?int
    {
        $normalized = LookupResolver::normalize($raw);
        $id = $this->lookups->find($type, $normalized, $scope);

        if ($id !== null || $normalized === '' || ! $create || $scope === null) {
            return $id;
        }

        $this->report->lookupCreated($type);

        return $this->lookups->create($type, (string) $raw, $scope === 0 ? null : $scope);
    }
}
