<?php

use App\Services\Export\CellStyle;
use App\Services\Export\TableStyle;
use App\Services\Pdf\ReportPdfRenderer;

function tableStyleSample(?string $border = 'BFBFBF'): TableStyle
{
    return new TableStyle(
        header: new CellStyle(fill: 'FFD966', color: '3F3F3F', bold: true),
        columns: [0 => new CellStyle(fill: 'F2F2F2'), 2 => new CellStyle(fill: 'FCE4D6')],
        totalDefault: new CellStyle(fill: 'FFFFFF', bold: true),
        totalColumns: [2 => new CellStyle(fill: 'E2EFDA', color: '375623', bold: true)],
        zeroColors: [2 => 'C65911'],
        borderColor: $border,
    );
}

it('gives a zero colour only to a zero decimal string of a column that has one', function (int $column, mixed $value, ?string $expected) {
    expect(tableStyleSample()->zeroColor($column, $value))->toBe($expected);
})->with([
    'zero' => [2, '0.00', 'C65911'],
    'plain zero' => [2, '0', 'C65911'],
    'negative zero' => [2, '-0.00', 'C65911'],
    'non-zero' => [2, '0.01', null],
    'negative' => [2, '-5.00', null],
    'other column' => [0, '0.00', null],
    'text' => [2, 'صفر', null],
    'integer value' => [2, 0, null],
    'null' => [2, null, null],
]);

it('renders the header attribute with fill, text colour, bold and border', function () {
    expect(tableStyleSample()->headerAttribute())
        ->toBe(' style="background-color: #FFD966; color: #3F3F3F; font-weight: bold; border: 1px solid #BFBFBF"');
});

it('renders a data attribute by column and swaps the colour of a zero amount', function () {
    $style = tableStyleSample();

    expect($style->dataAttribute(0, 'x'))->toBe(' style="background-color: #F2F2F2; border: 1px solid #BFBFBF"')
        ->and($style->dataAttribute(2, '5.00'))->toBe(' style="background-color: #FCE4D6; border: 1px solid #BFBFBF"')
        ->and($style->dataAttribute(2, '0.00'))->toBe(' style="background-color: #FCE4D6; color: #C65911; border: 1px solid #BFBFBF"')
        ->and($style->dataAttribute(1, '0.00'))->toBe(' style="border: 1px solid #BFBFBF"');
});

it('renders the total attribute with the column look or the default total look', function () {
    $style = tableStyleSample();

    expect($style->totalAttribute(2))->toBe(' style="background-color: #E2EFDA; color: #375623; font-weight: bold; border: 1px solid #BFBFBF"')
        ->and($style->totalAttribute(5))->toBe(' style="background-color: #FFFFFF; font-weight: bold; border: 1px solid #BFBFBF"');
});

it('renders nothing when a cell has no look and there is no border colour', function () {
    $style = new TableStyle(header: new CellStyle);

    expect($style->headerAttribute())->toBe('')
        ->and($style->dataAttribute(0, '0.00'))->toBe('');
});

it('renders a report with no style and no date line exactly as before', function () {
    $html = app(ReportPdfRenderer::class)->html('تقرير', ['أ', 'ب'], [['س', '0.00']], [['المجموع', '0.00']]);

    expect($html)->toContain('<th>أ</th>')->toContain('<td>س</td>')->toContain('<tr class="total">')
        ->not->toContain('style="')
        ->not->toContain('<div class="report-date">')
        ->toContain('<table class="report" border="1" cellpadding="3">');
});
