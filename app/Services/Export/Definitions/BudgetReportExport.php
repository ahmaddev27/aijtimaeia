<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Models\User;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use App\Services\Budgets\BudgetSheetStyle;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportDefinition;
use App\Services\Export\HasTableStyle;
use App\Services\Export\ProvidesReportHeading;
use App\Services\Export\TableStyle;
use App\Services\Export\TotalsInWorkbook;
use App\Support\BusinessTime;

/**
 * The monthly budget report of one currency: a row per active governorate, then the funds, then «المجموع الكلي», as the
 * page shows it. Its PDF keeps the print-time line above the title (owner decision, an exception to the other reports),
 * and its colours follow the committee's sheet through HasTableStyle.
 */
final class BudgetReportExport implements ExportDefinition, HasTableStyle, ProvidesReportHeading, TotalsInWorkbook
{
    public const KEY = 'budget_report';

    private const COLUMN_KEYS = ['number', 'name', 'spent', 'monthly', 'carried', 'available', 'extra', 'remaining'];

    /** The tables of the period last asked for: the manager asks for the rows, the count and the totals of one export. */
    private ?BudgetPeriod $computedFor = null;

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
        return BudgetPeriod::rules();
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return new ExportCriteria(query: BudgetPeriod::fromInput($input));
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
        return $this->period($criteria)->toArray();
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

    public function tableStyle(ExportCriteria $criteria): TableStyle
    {
        return BudgetSheetStyle::make();
    }

    public function pdfTitle(ExportCriteria $criteria): string
    {
        $period = $this->period($criteria);

        return (string) __('budgets.report.pdf_title', [
            'currency' => 'ال'.$period->currency->label(),
            'month' => $period->month->name(),
            'year' => (string) $period->month->year,
        ]);
    }

    /** `التاريخ : dd-mm-yyyy  h:mm ص/م`, the moment of printing in business time. */
    public function pdfDateLine(): string
    {
        $now = BusinessTime::now();

        return (string) __('budgets.report.date_line', [
            'date' => $now->format('d-m-Y'),
            'time' => $now->format('g:i').' '.($now->hour < 12 ? 'ص' : 'م'),
        ]);
    }

    /** @return array{rows: list<list<scalar|null>>, totals: list<list<scalar|null>>} */
    private function tablesOf(ExportCriteria $criteria): array
    {
        $period = $this->period($criteria);

        if ($this->computedFor != $period) {
            $this->tables = $this->report->tables($period);
            $this->computedFor = $period;
        }

        return $this->tables;
    }

    private function period(ExportCriteria $criteria): BudgetPeriod
    {
        /** @var BudgetPeriod */
        return $criteria->query;
    }
}
