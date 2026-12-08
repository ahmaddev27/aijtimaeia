<?php

use App\Services\Budgets\BudgetSheetStyle;
use App\Services\Export\ExcelStreamWriter;

const TSX_COLUMNS = ['الرقم', 'المحافظة', 'المصروف', 'الشهري', 'المرحّل', 'المتوفر', 'الإضافي', 'المتبقي'];
const TSX_KEYS = ['number', 'name', 'spent', 'monthly', 'carried', 'available', 'extra', 'remaining'];

/**
 * @param  list<list<scalar|null>>  $rows
 * @return array{sheet: string, styles: string}
 */
function tsxWrite(array $rows, bool $withStyle, bool $explicitDefaults = false, int $totalRows = 0): array
{
    $path = tempnam(sys_get_temp_dir(), 'tsx');
    $writer = app(ExcelStreamWriter::class);
    match (true) {
        $withStyle => $writer->write($path, TSX_COLUMNS, TSX_KEYS, $rows, [], BudgetSheetStyle::make(), $totalRows),
        $explicitDefaults => $writer->write($path, TSX_COLUMNS, TSX_KEYS, $rows, [], null, 0),
        default => $writer->write($path, TSX_COLUMNS, TSX_KEYS, $rows, []),
    };
    $zip = new ZipArchive;
    $zip->open($path);
    $parts = ['sheet' => (string) $zip->getFromName('xl/worksheets/sheet1.xml'), 'styles' => (string) $zip->getFromName('xl/styles.xml')];
    $zip->close();
    unlink($path);

    return $parts;
}

function tsxRgb(SimpleXMLElement $node): string
{
    return strtoupper(substr((string) $node['rgb'], -6));
}

/** @return list<array{bold: bool, color: string, fill: string, border: array<string, string>}> one entry per cell style id */
function tsxStyles(string $stylesXml): array
{
    $xml = simplexml_load_string($stylesXml);
    $fonts = $fills = $borders = [];
    foreach ($xml->fonts->font as $font) {
        $fonts[] = ['bold' => isset($font->b), 'color' => isset($font->color) ? tsxRgb($font->color) : ''];
    }
    foreach ($xml->fills->fill as $fill) {
        $fills[] = isset($fill->patternFill->fgColor) ? tsxRgb($fill->patternFill->fgColor) : '';
    }
    foreach ($xml->borders->border as $border) {
        $borders[] = collect(['left', 'right', 'top', 'bottom'])
            ->mapWithKeys(fn (string $side): array => [$side => isset($border->{$side}->color) ? tsxRgb($border->{$side}->color) : ''])
            ->all();
    }
    $styles = [];
    foreach ($xml->cellXfs->xf as $xf) {
        $styles[] = $fonts[(int) $xf['fontId']] + ['fill' => $fills[(int) $xf['fillId']] ?? '', 'border' => $borders[(int) $xf['borderId']] ?? []];
    }

    return $styles;
}

/** The look of one cell by its reference, e.g. «C2». */
function tsxCell(array $parts, string $reference): array
{
    $sheet = simplexml_load_string($parts['sheet']);
    foreach ($sheet->sheetData->row as $row) {
        foreach ($row->c as $cell) {
            if ((string) $cell['r'] === $reference) {
                return tsxStyles($parts['styles'])[(int) $cell['s']];
            }
        }
    }
    throw new RuntimeException("cell not found: {$reference}");
}

/** @return list<list<scalar|null>> */
function tsxRows(): array
{
    return [
        [1, 'محافظة أولى', '0.00', '100.00', '0.00', '100.00', '0.00', '100.00'],
        [2, 'محافظة ثانية', '50.00', '0.00', '0.00', '0.00', '0.00', '0.00'],
        [null, 'المجموع الكلي', '0.00', '100.00', '0.00', '100.00', '0.00', '100.00'],
    ];
}

it('fills the header gold with bold dark text', function () {
    $parts = tsxWrite(tsxRows(), true, totalRows: 1);

    expect(tsxCell($parts, 'A1'))->toMatchArray(['fill' => 'FFD966', 'color' => '3F3F3F', 'bold' => true])
        ->and(tsxCell($parts, 'H1'))->toMatchArray(['fill' => 'FFD966', 'bold' => true]);
});

it('colours the data columns: grey number and name, blue monthly, peach amounts', function () {
    $parts = tsxWrite(tsxRows(), true, totalRows: 1);

    expect(tsxCell($parts, 'A2')['fill'])->toBe('F2F2F2')
        ->and(tsxCell($parts, 'B2')['fill'])->toBe('F2F2F2')
        ->and(tsxCell($parts, 'D2')['fill'])->toBe('DAEEF3')
        ->and(tsxCell($parts, 'C2')['fill'])->toBe('FCE4D6')
        ->and(tsxCell($parts, 'H3')['fill'])->toBe('FCE4D6');
});

it('turns a zero in the spent and remaining columns orange-red, and only there and only for zero', function () {
    $parts = tsxWrite(tsxRows(), true, totalRows: 1);

    expect(tsxCell($parts, 'C2')['color'])->toBe('C65911')
        ->and(tsxCell($parts, 'H3')['color'])->toBe('C65911')
        ->and(tsxCell($parts, 'C3')['color'])->not->toBe('C65911')
        ->and(tsxCell($parts, 'H2')['color'])->not->toBe('C65911')
        ->and(tsxCell($parts, 'D3')['color'])->not->toBe('C65911');
});

it('styles the total row bold, with a green remaining cell, and no zero colour', function () {
    $parts = tsxWrite(tsxRows(), true, totalRows: 1);

    expect(tsxCell($parts, 'B4'))->toMatchArray(['fill' => 'FFFFFF', 'bold' => true])
        ->and(tsxCell($parts, 'E4'))->toMatchArray(['fill' => 'FCE4D6', 'bold' => true])
        ->and(tsxCell($parts, 'H4'))->toMatchArray(['fill' => 'E2EFDA', 'color' => '375623', 'bold' => true])
        ->and(tsxCell($parts, 'C4')['color'])->not->toBe('C65911');
});

it('draws the borders of every cell in the style colour', function () {
    $parts = tsxWrite(tsxRows(), true, totalRows: 1);

    foreach (['A1', 'C2', 'H4'] as $reference) {
        expect(tsxCell($parts, $reference)['border'])->toBe(['left' => 'BFBFBF', 'right' => 'BFBFBF', 'top' => 'BFBFBF', 'bottom' => 'BFBFBF']);
    }
});

it('keeps the shared look when no style is passed: yellow header, black borders, no other fill', function () {
    $parts = tsxWrite(tsxRows(), false);

    expect(tsxCell($parts, 'A1'))->toMatchArray(['fill' => 'FFFF00', 'bold' => true])
        ->and(tsxCell($parts, 'A1')['border']['left'])->toBe('000000')
        ->and(tsxCell($parts, 'C2')['bold'])->toBeFalse()
        ->and(tsxCell($parts, 'C2')['fill'])->not->toBe('FCE4D6')
        ->and(tsxCell($parts, 'C2')['border']['top'])->toBe('000000');
});

it('writes the same sheet and styles with the new optional arguments left out or passed as defaults', function () {
    $left = tsxWrite(tsxRows(), false);
    $explicit = tsxWrite(tsxRows(), false, explicitDefaults: true);

    expect($explicit['sheet'])->toBe($left['sheet'])->and($explicit['styles'])->toBe($left['styles']);
});

it('returns the number of data rows without the total rows', function () {
    $path = tempnam(sys_get_temp_dir(), 'tsx');

    $count = app(ExcelStreamWriter::class)->write($path, TSX_COLUMNS, TSX_KEYS, tsxRows(), [], BudgetSheetStyle::make(), 1);
    unlink($path);

    expect($count)->toBe(2);
});
