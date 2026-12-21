<?php

use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CaseImportWorkbook;

uses(RefreshDatabase::class);

afterEach(fn () => CaseImportWorkbook::cleanup());

it('reads the header and the filled rows with their Excel row numbers', function () {
    $path = CaseImportWorkbook::write([
        CaseImportWorkbook::row(CaseImportWorkbook::newPerson()),
        [],
        CaseImportWorkbook::row(CaseImportWorkbook::newPerson()),
    ]);

    $sheet = app(CaseImportReader::class)->read($path);

    expect($sheet->header)->toHaveCount(count(CaseImportWorkbook::headers()))
        ->and(array_keys($sheet->rows))->toBe([2, 4]);
});

it('reads a date cell as a date or its serial and a number as a number', function () {
    $path = CaseImportWorkbook::write([CaseImportWorkbook::row(CaseImportWorkbook::newPerson([
        'phone_primary' => new DateTimeImmutable('1991-02-03'),
        'amount' => 4,
    ]))]);

    $cells = array_values(app(CaseImportReader::class)->read($path)->rows)[0];
    $keys = CaseImportWorkbook::keys();

    // The reader may hand back a date object or the Excel serial of the cell; the converter reads both the same way.
    expect(CaseImportConverter::date($cells[array_search('phone_primary', $keys, true)])->value)->toBe('1991-02-03')
        ->and($cells[array_search('amount', $keys, true)])->toBe(4);
});

it('reads the sheet of the template by name even when it is not the first', function () {
    $path = CaseImportWorkbook::write([CaseImportWorkbook::row(CaseImportWorkbook::newPerson())], null, 'دراسات الحالة');

    expect(app(CaseImportReader::class)->read($path)->rows)->toHaveCount(1);
});

it('refuses a file with more than 500 rows', function () {
    $row = CaseImportWorkbook::row(CaseImportWorkbook::newPerson());
    $path = CaseImportWorkbook::write(array_fill(0, CaseImportColumns::MAX_ROWS + 1, $row));

    app(CaseImportReader::class)->read($path);
})->throws(CaseImportFileException::class);

it('refuses the header only template with the message of an empty file', function () {
    // The message is read inside the test: at file load the translator is not booted yet.
    expect(fn () => app(CaseImportReader::class)->read(CaseImportWorkbook::write([])))
        ->toThrow(CaseImportFileException::class, __('case_study_import.errors.empty'));
});

it('refuses a valid zip whose sheet xml is corrupt with the unreadable message', function () {
    $path = CaseImportWorkbook::write([CaseImportWorkbook::row(CaseImportWorkbook::newPerson())]);
    $zip = new ZipArchive;
    $zip->open($path);
    $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet><sheetData><row r="1"><c r="A1" t="s"><v>999</v></c></row>');
    $zip->close();

    expect(fn () => app(CaseImportReader::class)->read($path))
        ->toThrow(CaseImportFileException::class, __('case_study_import.errors.unreadable'));
});

it('refuses a file that is not a workbook', function () {
    $path = tempnam(sys_get_temp_dir(), 'not-xlsx');
    file_put_contents($path, 'plain text');

    try {
        app(CaseImportReader::class)->read($path);
    } finally {
        unlink($path);
    }
})->throws(CaseImportFileException::class);
