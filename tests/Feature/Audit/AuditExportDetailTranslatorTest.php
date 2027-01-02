<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\ExternalCaseStatus;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\IntakeTicketDisplayStatus;
use App\Enums\MartyrLinkStatus;
use App\Enums\PersonSource;
use App\Enums\SearchType;
use App\Models\User;
use App\Providers\ExportServiceProvider;
use App\Services\Audit\AuditExportDetailTranslator;
use App\Services\Audit\AuditFilters;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\CaseStudies\CaseStudyListFilters;
use App\Services\CaseStudies\PendingQueueFilters;
use App\Services\DataReview\DataReviewFilters;
use App\Services\Export\Definitions\AuditLogExport;
use App\Services\Export\Definitions\BudgetReportExport;
use App\Services\Export\Definitions\CaseStudiesExport;
use App\Services\Export\Definitions\CaseStudyContactSheetExport;
use App\Services\Export\Definitions\CaseStudyReportExport;
use App\Services\Export\Definitions\DataReviewsExport;
use App\Services\Export\Definitions\DisbursementReportExport;
use App\Services\Export\Definitions\ExternalCaseBatchExport;
use App\Services\Export\Definitions\ExternalCasesExport;
use App\Services\Export\Definitions\IntakeTicketLogExport;
use App\Services\Export\Definitions\IntakeTicketsExport;
use App\Services\Export\Definitions\MartyrsExport;
use App\Services\Export\Definitions\PendingCaseStudiesExport;
use App\Services\Export\Definitions\PersonsExport;
use App\Services\Export\Definitions\SavedListExport;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportRegistry;
use App\Services\Export\WorkbookDefinition;
use App\Services\ExternalCases\ExternalCaseExportQuery;
use App\Services\ExternalCases\ExternalCaseListFilters;
use App\Services\Intake\IntakeTicketExportFilters;
use App\Services\Intake\IntakeTicketFilters;
use App\Services\Martyrs\MartyrFilters;
use App\Services\Reports\CaseStudyReportFilters;
use App\Services\Reports\PersonReportFilters;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQuery;
use Carbon\CarbonImmutable;

function exportTranslator(): AuditExportDetailTranslator
{
    return app(AuditExportDetailTranslator::class);
}

it('shows the Arabic title of a known export for the type and the table', function () {
    $entry = ['type' => 'report_disbursements', 'table' => 'report_disbursements'];

    expect(exportTranslator()->detail('type', 'report_disbursements', $entry))->toBe('تقرير الصرف')
        ->and(exportTranslator()->detail('table', 'report_disbursements', $entry))->toBe('تقرير الصرف');
});

it('shows the printed letter by its Arabic name', function () {
    expect(exportTranslator()->detail('type', 'case_study_letter', []))->toBe('طباعة كتاب دراسة حالة');
});

it('shows the format by its label', function () {
    expect(exportTranslator()->detail('format', 'xlsx', []))->toBe('Excel')
        ->and(exportTranslator()->detail('format', 'pdf', []))->toBe('PDF')
        ->and(exportTranslator()->detail('format', 'sql', []))->toBe('ملف SQL')
        ->and(exportTranslator()->detail('format', 'odt', []))->toBeNull();
});

it('shows the columns by the headings of the definition named in the entry', function () {
    $entry = ['type' => 'report_disbursements', 'columns' => ['governorate', 'count', 'amount', 'currency']];

    expect(exportTranslator()->detail('columns', $entry['columns'], $entry))->toBe('المحافظة، العدد، المبلغ، العملة');
});

it('keeps a column the definition does not know as it was written', function () {
    $entry = ['type' => 'report_disbursements', 'columns' => ['count', 'removed_column']];

    expect(exportTranslator()->detail('columns', $entry['columns'], $entry))->toBe('العدد، removed_column');
});

it('gives null for an unknown export, so the caller shows the value as before', function () {
    $entry = ['type' => 'gone_export', 'columns' => ['a']];

    expect(exportTranslator()->detail('type', 'gone_export', $entry))->toBeNull()
        ->and(exportTranslator()->detail('columns', ['a'], $entry))->toBeNull()
        ->and(exportTranslator()->detail('columns', ['a'], ['columns' => ['a']]))->toBeNull();
});

it('shows a refusal reason in Arabic', function () {
    expect(exportTranslator()->detail('refused', 'row_limit', []))->toBe('تجاوز الحد الأقصى لصفوف PDF')
        ->and(exportTranslator()->detail('refused', 'unknown', []))->toBeNull();
});

it('gives every registered export a title and a heading for each of its columns', function (string $class) {
    $definition = app($class);

    expect($definition->title())->not->toBe('')
        ->and($definition->columnHeadings())->not->toBeEmpty()
        ->and(array_filter($definition->columnHeadings(), fn ($heading) => ! is_string($heading) || $heading === ''))->toBeEmpty();
})->with(ExportServiceProvider::DEFINITIONS);

it('has a heading for every column key of the definitions with fixed columns', function () {
    foreach (app(ExportRegistry::class)->keys() as $key) {
        if ($key === 'persons') {
            continue; // its columns follow the user's saved choice
        }
        $definition = app(ExportRegistry::class)->find($key);
        $criteria = new ExportCriteria;

        expect(array_diff($definition->columnKeys($criteria), array_keys($definition->columnHeadings())))->toBe([], $key);
    }
});

it('shows the filter keys by the filter names of the definition named in the entry', function () {
    $entry = ['type' => 'report_disbursements', 'filter_keys' => ['from', 'to']];

    expect(exportTranslator()->detail('filter_keys', $entry['filter_keys'], $entry))->toBe('من تاريخ، إلى تاريخ');
});

it('keeps a filter key the definition does not know as it was written', function () {
    $entry = ['type' => 'report_disbursements', 'filter_keys' => ['from', 'removed_filter']];

    expect(exportTranslator()->detail('filter_keys', $entry['filter_keys'], $entry))->toBe('من تاريخ، removed_filter');
});

it('shows the text lengths by filter name with the length after it', function () {
    $entry = ['type' => 'report_disbursements', 'text_lengths' => ['to' => 10, 'from' => 10, 'removed_filter' => 3]];

    expect(exportTranslator()->detail('text_lengths', $entry['text_lengths'], $entry))->toBe('إلى تاريخ: 10، من تاريخ: 10، removed_filter: 3');
});

it('gives null for the filters of an unknown export or an empty list', function () {
    $gone = ['type' => 'gone_export'];

    expect(exportTranslator()->detail('filter_keys', ['from'], $gone))->toBeNull()
        ->and(exportTranslator()->detail('text_lengths', ['from' => 10], $gone))->toBeNull()
        ->and(exportTranslator()->detail('filter_keys', ['from'], []))->toBeNull()
        ->and(exportTranslator()->detail('filter_keys', [], ['type' => 'report_disbursements']))->toBeNull();
});

/** Every filter of a definition filled in, so the coverage test sees the whole key set its audit entry can carry. */
function fullCriteria(string $class): ExportCriteria
{
    $first = fn (string $enum): object => $enum::cases()[0];
    $day = CarbonImmutable::parse('2026-01-01');
    $query = match ($class) {
        AuditLogExport::class => new AuditFilters($day, $day, $first(AuditLogName::class), $first(AuditEvent::class), 1, $first(AuditSubjectType::class)),
        CaseStudiesExport::class, CaseStudyContactSheetExport::class => new CaseStudyListFilters($first(CaseStudyStatus::class), $day, $day, 1, 1, 1, 2026, $first(Currency::class)),
        DataReviewsExport::class => new DataReviewFilters(DataReviewStatus::Open, $first(DataReviewType::class), 'phone', 10, 1),
        PendingCaseStudiesExport::class => new PendingQueueFilters(1, 1, '2026-01-01', '2026-01-02'),
        IntakeTicketsExport::class => new IntakeTicketExportFilters(1, $day),
        IntakeTicketLogExport::class => new IntakeTicketFilters($day, 1, IntakeTicketDisplayStatus::Used, '12345678', 1, new SearchQuery(SearchType::Name, 'x'), 1, '2026-01-01', '2026-01-02'),
        PersonsExport::class => new PersonSearchCriteria(
            new SearchQuery($first(SearchType::class), 'x'),
            new PersonSearchFilters(1, 1, 1, 1, 1, true, true, $first(IdStatus::class), true, $first(Gender::class), $first(PersonSource::class), $first(CaseStudyStatus::class)),
        ),
        BudgetReportExport::class => new BudgetPeriod(new BudgetMonth(2026, 1), $first(Currency::class)),
        ExternalCaseBatchExport::class, SavedListExport::class => 1,
        MartyrsExport::class => new MartyrFilters('x', 1, MartyrLinkStatus::Open),
        ExternalCasesExport::class => new ExternalCaseExportQuery(new ExternalCaseListFilters($first(ExternalCaseStatus::class), 1, '2026-01-01', '2026-01-02', 5, 2026, 'x'), new User),
        CaseStudyReportExport::class, DisbursementReportExport::class => new CaseStudyReportFilters('2026-01-01', '2026-01-02', 1, $first(CaseStudyStatus::class), $first(Currency::class)),
        default => new PersonReportFilters(1, 1, 1, PersonReportFilters::LIST_LEADERSHIP, $first(DataReviewType::class), $first(DataReviewStatus::class)),
    };

    return new ExportCriteria(query: $query);
}

it('has a filter name for every filter key a registered export can put in its audit entry', function (string $class) {
    $definition = app($class);

    if ($definition instanceof WorkbookDefinition) {
        return expect($definition->auditFilters(new ExportCriteria))->toBe([]); // a workbook has no filters
    }
    $emitted = array_keys($definition->auditFilters(fullCriteria($class)));

    expect($emitted)->not->toBeEmpty()
        ->and(array_diff($emitted, array_keys($definition->filterLabels())))->toBe([], $class)
        ->and(array_filter($definition->filterLabels(), fn ($label) => ! is_string($label) || $label === ''))->toBeEmpty();
})->with(ExportServiceProvider::DEFINITIONS);
