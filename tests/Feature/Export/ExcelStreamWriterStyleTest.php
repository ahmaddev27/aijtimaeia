<?php

use App\Services\Export\ExcelStreamWriter;

/**
 * Writes a small sheet and returns its parsed parts: the sheet XML and one style description per cell style id.
 *
 * @param  list<scalar|null>  $row
 * @return array{sheet: SimpleXMLElement, styles: list<array<string, mixed>>}
 */
function exportedSheet(array $row, array $textColumns = []): array
{
    $path = tempnam(sys_get_temp_dir(), 'xls');
    app(ExcelStreamWriter::class)->write(
        $path, ['الاسم', 'رقم الهوية', 'الجوال'], ['full_name', 'national_id', 'created_at'], [$row], $textColumns,
    );
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml'));
    $styles = simplexml_load_string($zip->getFromName('xl/styles.xml'));
    $zip->close();
    unlink($path);

    return ['sheet' => $sheet, 'styles' => describeStyles($styles)];
}

/**
 * @return list<array<string, mixed>>
 */
function describeStyles(SimpleXMLElement $xml): array
{
    $fonts = $fills = $formats = $borders = [];
    foreach ($xml->fonts->font as $font) {
        $fonts[] = ['name' => (string) $font->name['val'], 'size' => (int) $font->sz['val'], 'bold' => isset($font->b)];
    }
    foreach ($xml->fills->fill as $fill) {
        $fills[] = strtoupper(substr((string) $fill->patternFill->fgColor['rgb'], -6));
    }
    foreach ($xml->borders->border as $border) {
        $borders[] = collect(['left', 'right', 'top', 'bottom'])
            ->mapWithKeys(fn (string $side): array => [$side => (string) $border->{$side}['style'].'/'.strtoupper(substr((string) $border->{$side}->color['rgb'], -6))])
            ->all();
    }
    foreach ($xml->numFmts->numFmt ?? [] as $format) {
        $formats[(int) $format['numFmtId']] = (string) $format['formatCode'];
    }
    $styles = [];
    foreach ($xml->cellXfs->xf as $xf) {
        $styles[] = $fonts[(int) $xf['fontId']] + [
            'fill' => $fills[(int) $xf['fillId']] ?? '',
            'border' => $borders[(int) $xf['borderId']] ?? [],
            'horizontal' => (string) $xf->alignment['horizontal'],
            'vertical' => (string) $xf->alignment['vertical'],
            'format' => $formats[(int) $xf['numFmtId']] ?? ((int) $xf['numFmtId'] === 49 ? '@' : 'General'),
        ];
    }

    return $styles;
}

/**
 * @param  array{sheet: SimpleXMLElement, styles: list<array<string, mixed>>}  $parsed
 * @return array<string, mixed>
 */
function styleOfCell(array $parsed, string $text): array
{
    foreach ($parsed['sheet']->sheetData->row as $row) {
        foreach ($row->c as $cell) {
            if ((string) ($cell->is->t ?? $cell->v) === $text) {
                return $parsed['styles'][(int) $cell['s']] + ['type' => (string) $cell['t']];
            }
        }
    }
    throw new RuntimeException("cell not found: {$text}");
}

it('writes every cell in the configured font and size, centred on both axes', function () {
    $parsed = exportedSheet(['خالد سالم', '000111222', '0591112233']); // @fake-pii

    foreach (['الاسم', 'خالد سالم'] as $text) {
        $style = styleOfCell($parsed, $text);
        expect($style)->toMatchArray(['name' => 'Sakkal Majalla', 'size' => 16, 'horizontal' => 'center', 'vertical' => 'center']);
    }
});

it('writes the header row bold on a yellow fill', function () {
    $parsed = exportedSheet(['خالد سالم', '000111222', '0591112233']); // @fake-pii

    expect(styleOfCell($parsed, 'الجوال'))->toMatchArray(['name' => 'Sakkal Majalla', 'size' => 16, 'bold' => true, 'fill' => 'FFFF00', 'horizontal' => 'center', 'vertical' => 'center'])
        ->and(styleOfCell($parsed, 'خالد سالم'))->toMatchArray(['bold' => false])
        ->and(styleOfCell($parsed, 'خالد سالم')['fill'])->not->toBe('FFFF00');
});

it('takes the font from config', function () {
    config(['export.excel.font_name' => 'Arial', 'export.excel.font_size' => 12]);

    expect(styleOfCell(exportedSheet(['س', 'ص', 'ع']), 'س'))->toMatchArray(['name' => 'Arial', 'size' => 12]);
});

it('keeps the sheet right to left', function () {
    expect((string) exportedSheet(['س', 'ص', 'ع'])['sheet']->sheetViews->sheetView['rightToLeft'])->toBeIn(['1', 'true']);
});

it('writes marked columns as text so the leading zero survives', function () {
    $parsed = exportedSheet(['خالد', 123456789, '0591112233'], [1, 2]); // @fake-pii

    $id = styleOfCell($parsed, '123456789');
    $phone = styleOfCell($parsed, '0591112233'); // @fake-pii

    expect($id)->toMatchArray(['type' => 'inlineStr', 'format' => '@'])
        ->and($phone)->toMatchArray(['type' => 'inlineStr', 'format' => '@', 'name' => 'Sakkal Majalla', 'horizontal' => 'center']);
});

it('starts the sheet with the header row, with no information block above it', function () {
    $parsed = exportedSheet(['خالد سالم', '000111222', '0591112233']); // @fake-pii
    $rows = $parsed['sheet']->sheetData->row;

    expect(count($rows))->toBe(2)
        ->and((string) $rows[0]['r'])->toBe('1')
        ->and((string) $rows[0]->c[0]->is->t)->toBe('الاسم')
        ->and((string) $rows[1]->c[0]->is->t)->toBe('خالد سالم');
});

it('freezes the header row', function () {
    $pane = exportedSheet(['س', 'ص', 'ع'])['sheet']->sheetViews->sheetView->pane;

    expect((string) $pane['state'])->toBe('frozen')
        ->and((int) $pane['ySplit'])->toBe(1);
});

it('draws a thin black border on every side of header and data cells', function () {
    $parsed = exportedSheet(['خالد سالم', '000111222', '0591112233'], [1, 2]); // @fake-pii
    $thin = ['left' => 'thin/000000', 'right' => 'thin/000000', 'top' => 'thin/000000', 'bottom' => 'thin/000000'];

    foreach (['الاسم', 'الجوال', 'خالد سالم', '000111222'] as $text) {
        expect(styleOfCell($parsed, $text)['border'])->toBe($thin);
    }
});

it('sets a width per column from its key: text wide, dates medium', function () {
    $cols = exportedSheet(['س', 'ص', 'ع'])['sheet']->cols->col;

    expect(count($cols))->toBe(3)
        ->and((float) $cols[0]['width'])->toBeGreaterThanOrEqual(35)->toBeLessThanOrEqual(45)
        ->and((float) $cols[1]['width'])->toBeGreaterThanOrEqual(14)->toBeLessThanOrEqual(18)
        ->and((float) $cols[2]['width'])->toBeGreaterThan((float) $cols[1]['width']);
});
