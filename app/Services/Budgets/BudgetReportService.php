<?php

namespace App\Services\Budgets;

use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Lookups\LookupMapCache;

/**
 * The budget figures, always read live: three grouped queries (the ledger, the disbursed case studies and the
 * disbursed humanitarian cases), never a stored counter, so a reverted disbursement drops out by itself.
 *
 * @phpstan-type Row array{governorate_id: int|null, name: string, currency: string, currency_label: string, allocated: string, studies: string, external: string, spent: string, remaining: string}
 */
class BudgetReportService
{
    public function __construct(
        private readonly GovernorateBudgetRepository $budgets,
        private readonly BudgetCalculator $calculator,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @return array{rows: list<Row>, totals: list<Row>} */
    public function report(BudgetFilters $filters): array
    {
        $lines = $this->lines($filters);
        $names = $this->lookups->governorates();

        return [
            'rows' => $this->sortedByName(array_map(fn (BudgetLine $line): array => $this->row($line, $names), $lines)),
            'totals' => array_map(fn (BudgetLine $line): array => $this->row($line, $names), $this->calculator->totals($lines)),
        ];
    }

    /** @return array{rows: list<list<scalar|null>>, totals: list<list<scalar|null>>} the lines of the Excel and PDF tables: one per governorate and currency, and one total per currency */
    public function tables(BudgetFilters $filters): array
    {
        $report = $this->report($filters);
        $cells = fn (array $row): array => [$row['name'], $row['currency_label'], $row['allocated'], $row['studies'], $row['external'], $row['spent'], $row['remaining']];

        return ['rows' => array_map($cells, $report['rows']), 'totals' => array_map($cells, $report['totals'])];
    }

    /** @return list<array{id: int, name: string}> every governorate by name, so one with no line yet can still be opened */
    public function governorates(): array
    {
        $options = [];
        foreach ($this->lookups->governorates() as $id => $name) {
            $options[] = ['id' => $id, 'name' => $name];
        }
        usort($options, fn (array $a, array $b): int => $a['name'] <=> $b['name']);

        return $options;
    }

    /** @return list<BudgetLine> */
    public function lines(BudgetFilters $filters): array
    {
        return $this->calculator->lines(
            $this->budgets->allocatedGroups($filters),
            $this->budgets->studySpentGroups($filters),
            $this->budgets->externalSpentGroups($filters),
        );
    }

    /**
     * @param  array<int, string>  $names
     * @return Row
     */
    private function row(BudgetLine $line, array $names): array
    {
        return [
            'governorate_id' => $line->governorateId,
            'name' => $line->governorateId === null ? (string) __('budgets.total') : ($names[$line->governorateId] ?? (string) __('budgets.unknown_governorate')),
            'currency' => $line->currency->value,
            'currency_label' => $line->currency->label(),
            ...$line->decimals(),
        ];
    }

    /**
     * @param  list<Row>  $rows
     * @return list<Row>
     */
    private function sortedByName(array $rows): array
    {
        // usort is stable, so the calculator's currency order holds inside a governorate. Unassigned spending goes last.
        usort($rows, fn (array $a, array $b): int => [$a['governorate_id'] === 0, $a['name']] <=> [$b['governorate_id'] === 0, $b['name']]);

        return $rows;
    }
}
