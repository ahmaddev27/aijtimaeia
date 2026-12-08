<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Budgets\BudgetFilters;
use App\Services\Budgets\BudgetReportService;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportDefinition;
use App\Services\Export\TotalsInWorkbook;

/** The budget report: one row per governorate and currency, then one total row per currency, as the page shows it. */
final class BudgetReportExport implements ExportDefinition, TotalsInWorkbook
{
    public const KEY = 'budget_report';

    private const COLUMN_KEYS = ['governorate', 'currency', 'allocated', 'studies', 'external', 'spent', 'remaining'];

    /** The tables of the criteria last asked for: the manager asks for the rows, the count and the totals of one export. */
    private ?BudgetFilters $computedFor = null;

    /** @var array{rows: list<list<scalar|null>>, totals: list<list<scalar|null>>} */
    private array $tables = ['rows' => [], 'totals' => []];

    public function __construct(private readonly BudgetReportService $report) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('budgets.report.title');
    }

    public function fileStem(): string
    {
        return 'budget-report';
    }

    public function permissions(): array
    {
        return [Permission::BudgetsView->value, Permission::ReportsExport->value];
    }

    public function supportsPdf(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return BudgetFilters::rules();
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return new ExportCriteria(query: BudgetFilters::fromInput($input));
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values($this->columnHeadings());
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::COLUMN_KEYS;
    }

    public function columnHeadings(): array
    {
        return (array) __('budgets.report.columns');
    }

    public function filterLabels(): array
    {
        return (array) __('budgets.attributes');
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return $this->filters($criteria)->toArray();
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        return $this->tablesOf($criteria)['rows'];
    }

    public function totalRows(ExportCriteria $criteria): array
    {
        return $this->tablesOf($criteria)['totals'];
    }

    public function count(ExportCriteria $criteria): int
    {
        return count($this->tablesOf($criteria)['rows']);
    }

    /** @return array{rows: list<list<scalar|null>>, totals: list<list<scalar|null>>} */
    private function tablesOf(ExportCriteria $criteria): array
    {
        $filters = $this->filters($criteria);

        if ($this->computedFor !== $filters) {
            $this->tables = $this->report->tables($filters);
            $this->computedFor = $filters;
        }

        return $this->tables;
    }

    private function filters(ExportCriteria $criteria): BudgetFilters
    {
        /** @var BudgetFilters */
        return $criteria->query;
    }
}
