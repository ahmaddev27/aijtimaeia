<?php

namespace App\Services\Import\CaseStudies;

use App\Enums\CaseStudySenderType;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Import\LookupResolver;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;

/**
 * Governorate, sector and region by name (issue #253), from the cached lookup maps and the alias table read once.
 * The order is the one of the legacy import: a scoped alias, a global alias, the name inside the parent, then a name
 * that is unique across the table. No query runs per row.
 */
class CaseImportLookups
{
    /** @var array<string, array<int, array<string, int>>>|null type => scope id => normalized alias => target id */
    private ?array $aliases = null;

    /** @var array<string, array<int, array<string, int>>>|null type => parent id => normalized name => id */
    private ?array $names = null;

    /** @var array<string, int|false>|null normalized name of an active committee => id; false when two active committees share it */
    private ?array $committees = null;

    /** @var array<string, array{budget_fund_id: int|null, budget_governorate_id: int|null}|false>|null normalized name of an active fund or governorate => the line it charges; false when two share the name */
    private ?array $budgetSources = null;

    public function __construct(
        private readonly LookupMapCache $cache,
        private readonly CaseStudyImportRepository $repository,
    ) {}

    /**
     * @return array{governorate_id: int|null, sector_id: int|null, region_id: int|null, errors: array<string, string>} errors by column key
     */
    public function resolve(?string $governorate, ?string $sector, ?string $region): array
    {
        $errors = [];
        $governorateId = $this->find(LookupResolver::GOVERNORATE, $governorate, null, 'governorate', $errors);
        $sectorId = $this->find(LookupResolver::SECTOR, $sector, $governorateId, 'sector', $errors);
        $regionId = $this->find(LookupResolver::REGION, $region, $sectorId, 'region', $errors);

        $sectorId ??= $regionId === null ? null : ($this->cache->regions()[$regionId][1] ?? null);
        $governorateId ??= $sectorId === null ? null : ($this->cache->sectors()[$sectorId][1] ?? null);

        return ['governorate_id' => $governorateId, 'sector_id' => $sectorId, 'region_id' => $regionId, 'errors' => $errors];
    }

    /**
     * The sending party of a row: the name of an active committee (after ArabicNormalizer) links to it and takes its
     * printed name; any other text stays a free text, also the name of a committee that is no longer active.
     *
     * @return array{sender_type: string, sender_committee_id: int|null, sender_name: string}|null null when two active committees share the name, so nothing is guessed
     */
    public function sender(string $text): ?array
    {
        $id = $this->committeeIds()[ArabicNormalizer::forSearch($text)] ?? null;
        if ($id === false) {
            return null;
        }

        return $id === null
            ? ['sender_type' => CaseStudySenderType::Other->value, 'sender_committee_id' => null, 'sender_name' => $text]
            : ['sender_type' => CaseStudySenderType::Committee->value, 'sender_committee_id' => $id, 'sender_name' => $this->cache->activeCommittees()[$id]];
    }

    /**
     * The «جهة الصرف» of a row: the name of an active fund or of an active governorate, the two kinds of line the
     * disbursement form offers (CaseStudyFieldRules::budgetLineRules). A name that is neither, or that two lines share,
     * is null, so nothing is guessed. The governorate is returned as named: the study's own one is decided at the write.
     *
     * @return array{budget_fund_id: int|null, budget_governorate_id: int|null}|null
     */
    public function budgetSource(string $text): ?array
    {
        $found = $this->budgetSources()[ArabicNormalizer::forSearch($text)] ?? false;

        return $found === false ? null : $found;
    }

    /** A sector must belong to the governorate and a region to the sector; a missing level skips its check. */
    public function consistent(?int $governorateId, ?int $sectorId, ?int $regionId): bool
    {
        $sectorGovernorate = $sectorId === null ? null : ($this->cache->sectors()[$sectorId][1] ?? 0);
        $regionSector = $regionId === null ? null : ($this->cache->regions()[$regionId][1] ?? 0);

        return ($sectorGovernorate === null || $governorateId === null || $sectorGovernorate === $governorateId)
            && ($regionSector === null || $sectorId === null || $regionSector === $sectorId);
    }

    /** @return array<string, array{budget_fund_id: int|null, budget_governorate_id: int|null}|false> */
    private function budgetSources(): array
    {
        if ($this->budgetSources === null) {
            $this->budgetSources = [];
            $active = $this->repository->activeBudgetSources();
            foreach ($active['funds'] as $id => $name) {
                $this->addBudgetSource($name, ['budget_fund_id' => $id, 'budget_governorate_id' => null]);
            }
            foreach ($active['governorates'] as $id => $name) {
                $this->addBudgetSource($name, ['budget_fund_id' => null, 'budget_governorate_id' => $id]);
            }
        }

        return $this->budgetSources;
    }

    /** @param  array{budget_fund_id: int|null, budget_governorate_id: int|null}  $line */
    private function addBudgetSource(string $name, array $line): void
    {
        $key = ArabicNormalizer::forSearch($name);
        $this->budgetSources[$key] = isset($this->budgetSources[$key]) ? false : $line;
    }

    /** @return array<string, int|false> */
    private function committeeIds(): array
    {
        if ($this->committees === null) {
            $this->committees = [];
            foreach ($this->cache->activeCommittees() as $id => $name) {
                $key = ArabicNormalizer::forSearch($name);
                $this->committees[$key] = isset($this->committees[$key]) ? false : $id;
            }
        }

        return $this->committees;
    }

    /** @param  array<string, string>  $errors */
    private function find(string $type, ?string $raw, ?int $scope, string $column, array &$errors): ?int
    {
        $key = $raw === null ? '' : ArabicNormalizer::forSearch($raw);
        if ($key === '') {
            return null;
        }
        $id = $this->aliases()[$type][$scope ?? -1][$key] ?? $this->aliases()[$type][0][$key] ?? $this->byName($type, $scope, $key);
        $id === null && $errors[$column] = (string) __('case_study_import.errors.unknown_value');

        return $id;
    }

    /** Inside the parent when it is known, else the name must be the only one of its table. */
    private function byName(string $type, ?int $scope, string $key): ?int
    {
        return $this->names()[$type][$scope ?? -1][$key] ?? null;
    }

    /** @return array<string, array<int, array<string, int>>> */
    private function aliases(): array
    {
        if ($this->aliases === null) {
            $this->aliases = [];
            foreach ($this->repository->lookupAliases() as $alias) {
                $this->aliases[$alias['type']][$alias['scope_id']][$alias['alias_normalized']] = $alias['target_id'];
            }
        }

        return $this->aliases;
    }

    /**
     * Scope -1 holds the names that exist once in the whole table; a name that two parents share is left out.
     *
     * @return array<string, array<int, array<string, int>>>
     */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }
        $this->names = [LookupResolver::GOVERNORATE => [-1 => $this->normalized($this->cache->governorates())]];
        $this->names[LookupResolver::SECTOR] = $this->grouped($this->cache->sectors());
        $this->names[LookupResolver::REGION] = $this->grouped($this->cache->regions());

        return $this->names;
    }

    /**
     * @param  array<int, string>  $names
     * @return array<string, int>
     */
    private function normalized(array $names): array
    {
        $map = [];
        foreach ($names as $id => $name) {
            $map[ArabicNormalizer::forSearch($name)] = $id;
        }

        return $map;
    }

    /**
     * @param  array<int, array{0: string, 1: int}>  $rows  id => [name, parent id]
     * @return array<int, array<string, int>>
     */
    private function grouped(array $rows): array
    {
        $groups = [];
        $seen = [];
        foreach ($rows as $id => [$name, $parent]) {
            $key = ArabicNormalizer::forSearch($name);
            $groups[$parent][$key] = $id;
            $seen[$key] = isset($seen[$key]) ? false : $id;
        }
        $groups[-1] = array_filter($seen, fn (int|false $id): bool => $id !== false);

        return $groups;
    }
}
