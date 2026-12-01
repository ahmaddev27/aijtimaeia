<?php

use App\Providers\ExportServiceProvider;
use App\Services\Audit\AuditExportDetailTranslator;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportRegistry;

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
