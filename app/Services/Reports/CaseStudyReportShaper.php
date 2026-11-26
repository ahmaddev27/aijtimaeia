<?php

namespace App\Services\Reports;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Services\Lookups\LookupMapCache;

/**
 * Turns the cached aggregate groups into what the pages and the exports show: breakdowns by governorate and status,
 * and one total per currency. Governorate names are read from the lookup cache here, never stored in the report cache.
 *
 * @phpstan-type Group array{governorate_id: int|null, status?: string, currency: string|null, count: int, total: string|null}
 * @phpstan-type CurrencyRows list<array{currency: string, label: string, count: int, total: string}>
 */
class CaseStudyReportShaper
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * @param  list<Group>  $groups
     * @return array{count: int, currencies: CurrencyRows}
     */
    public function totals(array $groups): array
    {
        $all = CurrencyTotals::by($groups, fn (): string => 'all')['all'] ?? new CurrencyTotals;

        return ['count' => $all->count(), 'currencies' => $all->rows()];
    }

    /**
     * @param  list<Group>  $groups
     * @return list<array{governorate_id: int|null, name: string, count: int, currencies: CurrencyRows}>
     */
    public function byGovernorate(array $groups): array
    {
        $names = $this->lookups->governorates();
        $rows = [];

        foreach (CurrencyTotals::by($groups, fn (array $group): int => $group['governorate_id'] ?? 0) as $id => $totals) {
            $governorateId = $id === 0 ? null : (int) $id;
            $rows[] = [
                'governorate_id' => $governorateId,
                'name' => $this->governorateName($governorateId, $names),
                'count' => $totals->count(),
                'currencies' => $totals->rows(),
            ];
        }

        usort($rows, fn (array $a, array $b): int => [$a['governorate_id'] === null, $a['name']] <=> [$b['governorate_id'] === null, $b['name']]);

        return $rows;
    }

    /**
     * @param  list<Group>  $groups
     * @return list<array{status: string, label: string, count: int, currencies: CurrencyRows}>
     */
    public function byStatus(array $groups): array
    {
        $totals = CurrencyTotals::by($groups, fn (array $group): string => (string) $group['status']);

        return array_map(function (CaseStudyStatus $status) use ($totals): array {
            $row = $totals[$status->value] ?? new CurrencyTotals;

            return ['status' => $status->value, 'label' => $status->label(), 'count' => $row->count(), 'currencies' => $row->rows()];
        }, CaseStudyStatus::cases());
    }

    /**
     * One line per governorate (and status, when the groups have one) and currency, then one total line per currency.
     * Money is two cells, the amount and the currency name.
     *
     * @param  list<Group>  $groups
     * @return list<list<scalar|null>>
     */
    public function tableRows(array $groups, bool $withStatus): array
    {
        $names = $this->lookups->governorates();
        $rows = [];

        foreach ($this->sorted($groups) as $group) {
            $rows[] = [
                $this->governorateName($group['governorate_id'], $names),
                ...($withStatus ? [CaseStudyStatus::from($group['status'])->label()] : []),
                $group['count'],
                $group['total'],
                $group['currency'] === null ? '' : Currency::from($group['currency'])->label(),
            ];
        }

        return [...$rows, ...$this->totalLines($groups, $withStatus)];
    }

    /**
     * @param  list<Group>  $groups
     * @return list<list<scalar|null>>
     */
    private function totalLines(array $groups, bool $withStatus): array
    {
        return array_map(fn (array $total): array => [
            (string) __('reports_cases.total'),
            ...($withStatus ? [''] : []),
            $total['count'],
            $total['total'],
            $total['label'],
        ], $this->totals($groups)['currencies']);
    }

    /**
     * @param  list<Group>  $groups
     * @return list<Group>
     */
    private function sorted(array $groups): array
    {
        $order = array_column(Currency::cases(), 'value');
        $key = fn (array $group): array => [$group['governorate_id'] ?? PHP_INT_MAX, $group['status'] ?? '', $group['currency'] === null ? PHP_INT_MAX : array_search($group['currency'], $order, true)];
        usort($groups, fn (array $a, array $b): int => $key($a) <=> $key($b));

        return $groups;
    }

    /** @param  array<int, string>  $names */
    private function governorateName(?int $id, array $names): string
    {
        return ($id === null ? null : ($names[$id] ?? null)) ?? (string) __('reports_cases.no_governorate');
    }
}
