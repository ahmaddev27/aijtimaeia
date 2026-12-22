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

    /** @var array<string, int>|null governorate key => id, see governorateIds() */
    private ?array $governorates = null;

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
     * printed name. A governorate, also written «محافظة X» or with other spacing, is an other sender with the
     * registry's name, as the governorate portal writes it; `sender_governorate_id` stays empty, because it marks a
     * study made from that governorate's own letter (#211). Any other text stays a free text, also the name of a
     * committee that is no longer active.
     *
     * @return array{sender_type: string, sender_committee_id: int|null, sender_name: string}|null null when two active committees share the name, so nothing is guessed
     */
    public function sender(string $text): ?array
    {
        $key = ArabicNormalizer::forSearch($text);
        $id = $this->committeeIds()[$key] ?? null;
        if ($id === false) {
            return null;
        }

        return $id === null
            ? ['sender_type' => CaseStudySenderType::Other->value, 'sender_committee_id' => null, 'sender_name' => $this->governorateName($key) ?? $text]
            : ['sender_type' => CaseStudySenderType::Committee->value, 'sender_committee_id' => $id, 'sender_name' => $this->cache->activeCommittees()[$id]];
    }

    /**
     * How a sender from sender() reads in the check: a governorate is stored as an other sender, yet the user should see
     * that it was recognised, not taken for a typo.
     *
     * @param  array{sender_type: string, sender_committee_id: int|null, sender_name: string}  $sender
     */
    public function senderKind(array $sender): string
    {
        $isGovernorate = $sender['sender_type'] === CaseStudySenderType::Other->value
            && in_array($sender['sender_name'], $this->cache->governorates(), true);

        return $isGovernorate ? 'governorate' : $sender['sender_type'];
    }

    private function governorateName(string $key): ?string
    {
        $id = $this->governorateIds()[self::governorateKey($key)] ?? null;

        return $id === null ? null : ($this->cache->governorates()[$id] ?? null);
    }

    /**
     * The «جهة الصرف» of a row: the name of an active fund or of an active governorate, the two kinds of line the
     * disbursement form offers (CaseStudyFieldRules::budgetLineRules). A name that is neither, or that two lines share,
     * is null, so nothing is guessed: also a fund name that is a governorate once «محافظة» and spaces are dropped. The
     * governorate is returned as named: the study's own one is decided at the write.
     *
     * @return array{budget_fund_id: int|null, budget_governorate_id: int|null}|null
     */
    public function budgetSource(string $text): ?array
    {
        $key = ArabicNormalizer::forSearch($text);
        $byName = $this->budgetSources()[$key] ?? null;
        $byGovernorate = $this->budgetSources()[self::governorateKey($key)] ?? null;
        $ambiguous = $byName === false || $byGovernorate === false
            || ($byName !== null && $byGovernorate !== null && $byName !== $byGovernorate);

        return $ambiguous ? null : ($byName ?? $byGovernorate);
    }

    /**
     * Files write a governorate as «محافظة X» and with or without the space inside a two-word name, while the
     * registry keeps the bare name. So a governorate is compared without a leading «محافظة» and without spaces.
     */
    public static function governorateKey(string $normalized): string
    {
        $prefix = ArabicNormalizer::forSearch('محافظة');
        $bare = (string) preg_replace('/^'.preg_quote($prefix, '/').'\s*(?=\S)/u', '', $normalized);

        return (string) preg_replace('/\s+/u', '', $bare);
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
                $this->addBudgetSource(ArabicNormalizer::forSearch($name), ['budget_fund_id' => $id, 'budget_governorate_id' => null]);
            }
            foreach ($active['governorates'] as $id => $name) {
                $this->addBudgetSource(self::governorateKey(ArabicNormalizer::forSearch($name)), ['budget_fund_id' => null, 'budget_governorate_id' => $id]);
            }
        }

        return $this->budgetSources;
    }

    /** @param  array{budget_fund_id: int|null, budget_governorate_id: int|null}  $line */
    private function addBudgetSource(string $key, array $line): void
    {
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
        $nameKey = $type === LookupResolver::GOVERNORATE ? self::governorateKey($key) : $key;
        $id = $this->aliases()[$type][$scope ?? -1][$key] ?? $this->aliases()[$type][0][$key] ?? $this->byName($type, $scope, $nameKey);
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
        $this->names = [LookupResolver::GOVERNORATE => [-1 => $this->governorateIds()]];
        $this->names[LookupResolver::SECTOR] = $this->grouped($this->cache->sectors());
        $this->names[LookupResolver::REGION] = $this->grouped($this->cache->regions());

        return $this->names;
    }

    /**
     * Governorate key => id. Two governorates with the same key are left out, so nothing is guessed.
     *
     * @return array<string, int>
     */
    private function governorateIds(): array
    {
        if ($this->governorates === null) {
            $map = [];
            foreach ($this->cache->governorates() as $id => $name) {
                $key = self::governorateKey(ArabicNormalizer::forSearch($name));
                $map[$key] = isset($map[$key]) ? false : $id;
            }
            $this->governorates = array_filter($map, fn (int|false $id): bool => $id !== false);
        }

        return $this->governorates;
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
