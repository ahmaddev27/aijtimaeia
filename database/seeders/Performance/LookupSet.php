<?php

namespace Database\Seeders\Performance;

/**
 * Ids of the fake lookup rows, shaped for picking a consistent governorate, sector and region.
 */
final readonly class LookupSet
{
    /**
     * @param  list<int>  $governorateIds
     * @param  array<int, list<int>>  $sectorIdsByGovernorate
     * @param  array<int, list<int>>  $regionIdsBySector
     * @param  list<int>  $orgTaskIds
     * @param  list<int>  $committeeIds
     */
    public function __construct(
        public array $governorateIds,
        public array $sectorIdsByGovernorate,
        public array $regionIdsBySector,
        public array $orgTaskIds,
        public array $committeeIds,
    ) {}
}
