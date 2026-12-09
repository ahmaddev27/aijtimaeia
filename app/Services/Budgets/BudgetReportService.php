<?php

namespace App\Services\Budgets;

use App\Repositories\Contracts\BudgetFundRepository;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Lookups\LookupMapCache;

/**
 * The monthly sheet of one currency, always read live: the ledger, the disbursed case studies and the disbursed
 * humanitarian cases, one grouped query each, never a stored counter, so a reverted disbursement drops out by itself.
 * Rows are the active governorates in their order, then the funds, then the total.
 *
 * @phpstan-type Row array{number: int|null, key: string|null, name: string, spent: string, monthly: string, carried: string, available: string, extra: string, remaining: string}
 */
class BudgetReportService
{
    public function __construct(
        private readonly GovernorateBudgetRepository $budgets,
        private readonly BudgetFundRepository $funds,
        private readonly BudgetCalculator $calculator,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @return array{rows: list<Row>, total: Row} */
    public function report(BudgetPeriod $period): array
    {
        $lines = $this->lines($period);
        $rows = [];
        foreach ($lines as $index => $line) {
            $rows[] = $this->row($line, $index + 1);
        }

        return ['rows' => $rows, 'total' => $this->row(BudgetLine::total((string) __('budgets.grand_total'), $lines), null)];
    }

    /** @return array{rows: list<list<scalar|null>>, totals: list<list<scalar|null>>} the Excel and PDF tables in the sheet's column order, the total row apart */
    public function tables(BudgetPeriod $period): array
    {
        $report = $this->report($period);

        return ['rows' => array_map($this->cells(...), $report['rows']), 'totals' => [$this->cells($report['total'])]];
    }

    /**
     * @param  Row  $row
     * @return list<scalar|null>
     */
    public function cells(array $row): array
    {
        return [$row['number'], $row['name'], $row['spent'], $row['monthly'], $row['carried'], $row['available'], $row['extra'], $row['remaining']];
    }

    /** @return BudgetLine the one line, from the same calculator as the sheet but with grouped queries limited to it (no name: the caller has its own) */
    public function lineOf(BudgetLineRef $ref, BudgetPeriod $period): BudgetLine
    {
        return $this->line($ref, '', $this->figures($period, $ref)[$ref->key()] ?? null);
    }

    /** @return list<BudgetLine> */
    public function lines(BudgetPeriod $period): array
    {
        $figures = $this->figures($period, null);
        $lines = [];
        foreach ($this->candidates() as $key => [$ref, $name, $active]) {
            $line = $this->line($ref, $name, $figures[$key] ?? null);
            ($active || ! $line->isEmpty()) && $lines[] = $line;
        }

        return $lines;
    }

    /** @return array<string, array{ref: BudgetLineRef, spent: int, monthly: int, carried: int, extra: int}> */
    private function figures(BudgetPeriod $period, ?BudgetLineRef $line): array
    {
        return $this->calculator->figures(
            $this->budgets->entrySums($period, $line),
            $this->budgets->studySpend($period, $line),
            $this->budgets->externalSpend($period, $line),
        );
    }

    /** @return array<string, array{BudgetLineRef, string, bool}> every line that may appear, in the sheet's order */
    private function candidates(): array
    {
        $names = $this->lookups->governorates();
        $activeIds = $this->budgets->activeGovernorateIds();
        $candidates = [];
        foreach ($activeIds as $id) {
            $candidates['g'.$id] = [BudgetLineRef::governorate($id), $names[$id] ?? '', true];
        }
        foreach ($this->funds->all() as $fund) {
            $candidates['f'.$fund->id] = [BudgetLineRef::fund($fund->id), $fund->name, $fund->is_active];
        }
        // A governorate switched off after it got figures still shows them, so the total never hides money.
        foreach (array_diff_key($names, array_flip($activeIds)) as $id => $name) {
            $candidates['g'.$id] = [BudgetLineRef::governorate($id), $name, false];
        }

        return $candidates;
    }

    /** @param  array{ref: BudgetLineRef, spent: int, monthly: int, carried: int, extra: int}|null  $figure */
    private function line(BudgetLineRef $ref, string $name, ?array $figure): BudgetLine
    {
        return new BudgetLine($ref, $name, $figure['spent'] ?? 0, $figure['monthly'] ?? 0, $figure['carried'] ?? 0, $figure['extra'] ?? 0);
    }

    /** @return Row */
    private function row(BudgetLine $line, ?int $number): array
    {
        return ['number' => $number, 'key' => $line->ref?->key(), 'name' => $line->name] + $line->decimals();
    }
}
