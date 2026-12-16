<?php

namespace App\Services\Export\Definitions;

use App\Enums\CaseStudyStatus;
use App\Enums\ListDateBasis;
use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\Budgets\BudgetMonth;
use App\Services\CaseStudies\CaseStudyListFilters;
use App\Services\CaseStudies\ContactSheetRows;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Support\BusinessTime;
use Generator;
use Illuminate\Support\Arr;

/**
 * The monthly contact sheet (#350): one row per study of a month with the name, national ID, phone, governorate,
 * sector, region, task, amount, currency, weekday, date and sender, and nothing else. The weekday and
 * the date are those of the date that puts the study in the month. The month is read on the date the status decides (ListDateBasis::forStatus) and cut at business-day
 * midnight by the list filter itself. Needs `case_studies.view` too, because ID and phone are shown only to it.
 */
final class CaseStudyContactSheetExport extends ExcelOnlyDefinition
{
    public const KEY = 'case_study_contact_sheet';

    public const BATCH_SIZE = 1000;

    public const EARLIEST_MONTH = '2000-01';

    private const COLUMN_KEYS = ['name', 'national_id', 'phone', 'governorate', 'sector', 'region', 'task', 'amount', 'currency', 'day', 'date', 'sender'];

    public function __construct(
        private readonly CaseStudyListRepository $studies,
        private readonly ContactSheetRows $rows,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('case_studies.contact_sheet.title');
    }

    public function fileStem(): string
    {
        return 'case-studies-contact-sheet';
    }

    public function permissions(): array
    {
        return [Permission::CaseStudiesView->value, Permission::CaseStudiesExport->value];
    }

    public function rules(): array
    {
        return [
            'month' => [
                'required', 'bail', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/', 'date_format:Y-m',
                'after_or_equal:'.self::EARLIEST_MONTH, 'before_or_equal:'.BusinessTime::now()->format('Y-m'),
            ],
            ...Arr::only(CaseStudyListFilters::exportRules(), ['status', 'governorate_id', 'sender']),
        ];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        $month = BudgetMonth::ofDate($input['month'].'-01');
        $status = CaseStudyStatus::tryFrom((string) ($input['status'] ?? ''));

        return new ExportCriteria(query: CaseStudyListFilters::fromInput([
            'status' => $input['status'] ?? null,
            'governorate_id' => $input['governorate_id'] ?? null,
            'sender' => $input['sender'] ?? null,
            'date_from' => $month->startDate(),
            'date_to' => $month->endDate(),
            'date_basis' => ListDateBasis::forStatus($status)->value,
        ]));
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
        return (array) __('case_studies.contact_sheet.columns');
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [1, 2];
    }

    public function filterLabels(): array
    {
        return (array) __('case_studies.attributes');
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        $used = Arr::only($this->filters($criteria)->used(), ['status', 'governorate_id', 'sender']);

        return ['month' => true] + array_map(fn (): bool => true, $used);
    }

    /** @return Generator<int, list<scalar|null>> */
    public function rows(ExportCriteria $criteria): iterable
    {
        foreach ($this->studies->stream($this->filters($criteria), self::BATCH_SIZE)->chunk(self::BATCH_SIZE) as $chunk) {
            yield from $this->rows->present($chunk->all(), $this->filters($criteria)->dateBasis);
        }
    }

    private function filters(ExportCriteria $criteria): CaseStudyListFilters
    {
        /** @var CaseStudyListFilters */
        return $criteria->query;
    }
}
