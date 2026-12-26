<?php

use App\Services\SheetCheck\SheetCheckException;
use App\Services\SheetCheck\SheetCheckOptions;
use App\Services\SheetCheck\SheetFile;
use App\Services\SheetCheck\SheetFileReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

uses(RefreshDatabase::class);

afterEach(function () {
    foreach (glob(sys_get_temp_dir().'/sheet-reader-test-*') ?: [] as $path) {
        unlink($path);
    }
});

/**
 * @param  array<string, list<list<mixed>|Row>>  $sheets  name => rows
 * @param  list<string>  $hidden  names of the hidden worksheets
 */
function writeSheetWorkbook(array $sheets, array $hidden = []): string
{
    $path = sys_get_temp_dir().'/sheet-reader-test-'.bin2hex(random_bytes(8)).'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $first = true;
    foreach ($sheets as $name => $rows) {
        $sheet = $first ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $first = false;
        $sheet->setName($name);
        $sheet->setIsVisible(! in_array($name, $hidden, true));
        foreach ($rows as $row) {
            $writer->addRow($row instanceof Row ? $row : Row::fromValues($row));
        }
    }
    $writer->close();

    return $path;
}

/** Replaces the first worksheet by hand-written XML: formulas and merged cells as Excel stores them. */
function writeSheetXml(string $sheetData, string $after = ''): string
{
    $path = writeSheetWorkbook(['ورقة' => [['x']]]);
    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>'
        .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        ."<sheetData>{$sheetData}</sheetData>{$after}</worksheet>");
    $zip->close();

    return $path;
}

function inlineSheetCell(string $reference, string $text): string
{
    return "<c r=\"{$reference}\" t=\"inlineStr\"><is><t>{$text}</t></is></c>";
}

function readSheetFile(string $path, ?SheetCheckOptions $options = null): SheetFile
{
    return app(SheetFileReader::class)->read($path, $options ?? new SheetCheckOptions);
}

/** @return list<list<mixed>> */
function sheetNameRows(): array
{
    return [['الاسم'], ['سامر خالد التجريبي'], ['هدى سالم المثال']];
}

it('reads the first visible worksheet that holds rows and names the others', function () {
    $path = writeSheetWorkbook([
        'فارغة' => [],
        'مخفية' => sheetNameRows(),
        'الكشف' => sheetNameRows(),
        'نسخة' => sheetNameRows(),
    ], ['مخفية']);

    $file = readSheetFile($path);

    expect($file->sheet)->toBe(2)
        ->and($file->otherSheets)->toBe(['نسخة'])
        ->and(array_column($file->sheets, 'visible'))->toBe([true, false, true, true])
        ->and(array_column($file->rows, 'row'))->toBe([2, 3]);
});

it('passes over a cover worksheet that has no name and no ID column', function () {
    $path = writeSheetWorkbook([
        'الغلاف' => [['المبلغ'], [100], [200]],
        'الكشف' => sheetNameRows(),
    ]);

    $file = readSheetFile($path);

    expect($file->sheet)->toBe(1)
        ->and($file->otherSheets)->toBe(['الغلاف'])
        ->and($file->rows)->toHaveCount(2);
});

it('reads a hidden worksheet when it is chosen by index', function () {
    $path = writeSheetWorkbook(['الكشف' => sheetNameRows(), 'مخفية' => [['الاسم'], ['رامي وليد النموذج']]], ['مخفية']);

    $file = readSheetFile($path, new SheetCheckOptions(sheet: 1));

    expect($file->rows)->toHaveCount(1)
        ->and($file->otherSheets)->toBe(['الكشف']);
});

it('keeps the Excel row numbers and reads date cells', function () {
    $date = new Row([
        Cell::fromValue('سامر خالد التجريبي'),
        Cell::fromValue(new DateTimeImmutable('2025-03-01'), (new Style)->withFormat('dd-mm-yyyy')),
    ]);

    $file = readSheetFile(writeSheetWorkbook(['الكشف' => [['كشف تجريبي'], [], ['الاسم', 'التاريخ'], $date]]));

    expect($file->columns->headerRow)->toBe(3)
        ->and($file->rows[0]->row)->toBe(4)
        ->and($file->rows[0]->date)->toBe('2025-03-01')
        ->and($file->ignored)->toBe([['row' => 1, 'text' => 'كشف تجريبي']]);
});

it('takes the cached result of a formula and reads a merged cell once', function () {
    $path = writeSheetXml(
        '<row r="1">'.inlineSheetCell('A1', 'الاسم').inlineSheetCell('B1', 'المبلغ').'</row>'
        .'<row r="2"><c r="A2" t="str"><f>C9</f><v>سامر خالد التجريبي</v></c><c r="B2"><f>50+50</f><v>100</v></c></row>'
        .'<row r="3">'.inlineSheetCell('A3', 'هدى سالم المثال').'<c r="B3"><f>50+50</f></c></row>'
        .'<row r="5">'.inlineSheetCell('A5', 'رامي وليد النموذج').'<c r="B5"><v>200</v></c></row>',
        '<mergeCells count="1"><mergeCell ref="A3:A4"/></mergeCells>',
    );

    $file = readSheetFile($path);

    expect(array_column($file->rows, 'name'))->toBe(['سامر خالد التجريبي', 'هدى سالم المثال', 'رامي وليد النموذج'])
        ->and(array_column($file->rows, 'amount'))->toBe(['100.00', null, '200.00']);
});

it('returns no rows when there is no name and no ID column', function () {
    $file = readSheetFile(writeSheetWorkbook(['الكشف' => [['المبلغ'], [100], [200]]]));

    expect($file->columns->usable())->toBeFalse()
        ->and($file->rows)->toBe([])
        ->and($file->ignoredCount)->toBe(0);
});

it('refuses a worksheet that does not exist or holds nothing', function (array $sheets, ?int $index) {
    $path = writeSheetWorkbook($sheets);

    expect(fn () => readSheetFile($path, new SheetCheckOptions(sheet: $index)))
        ->toThrow(SheetCheckException::class, __('sheet_check.errors.empty'));
})->with([
    'no such worksheet' => [['الكشف' => [['الاسم']]], 5],
    'an empty worksheet chosen' => [['الكشف' => [['الاسم']], 'فارغة' => []], 1],
    'an empty workbook' => [['فارغة' => []], null],
]);

it('refuses a worksheet with too many physical rows', function () {
    $path = writeSheetXml('<row r="1">'.inlineSheetCell('A1', 'الاسم').'</row><row r="20001">'.inlineSheetCell('A20001', 'سامر').'</row>');

    expect(fn () => readSheetFile($path))
        ->toThrow(SheetCheckException::class, __('sheet_check.errors.too_many_rows', ['max' => SheetFile::MAX_PEOPLE]));
});

it('refuses an archive that unpacks to too much', function () {
    $path = writeSheetWorkbook(['الكشف' => sheetNameRows()]);
    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('xl/padding.bin', str_repeat('0', 61 * 1024 * 1024));
    $zip->close();

    expect(fn () => readSheetFile($path))
        ->toThrow(SheetCheckException::class, __('sheet_check.errors.unreadable'));
});

it('refuses a file that is not a workbook and a corrupt worksheet', function () {
    $text = sys_get_temp_dir().'/sheet-reader-test-'.bin2hex(random_bytes(8));
    file_put_contents($text, 'plain text');
    $corrupt = writeSheetXml('<row r="1"><c r="A1" t="s"><v>999</v></c></row><row');

    foreach ([$text, $corrupt] as $path) {
        expect(fn () => readSheetFile($path))
            ->toThrow(SheetCheckException::class, __('sheet_check.errors.unreadable'));
    }
});
