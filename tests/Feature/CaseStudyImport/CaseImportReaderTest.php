<?php

use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportReader;
use Tests\Support\CaseImportWorkbook;

afterEach(fn () => CaseImportWorkbook::cleanup());

it('reads the header and the filled rows with their Excel row numbers', function () {
    $path = CaseImportWorkbook::write([
        CaseImportWorkbook::row(CaseImportWorkbook::newPerson()),
        [],
        CaseImportWorkbook::row(CaseImportWorkbook::newPerson()),
    ]);

    $sheet = app(CaseImportReader::class)->read($path);

    expect($sheet->header)->toHaveCount(count(CaseImportColumns::HEADERS))
        ->and(array_keys($sheet->rows))->toBe([2, 4]);
});

it('keeps a date cell as a date and a number as a number', function () {
    $path = CaseImportWorkbook::write([CaseImportWorkbook::row(CaseImportWorkbook::newPerson([
        'birth_date' => new DateTimeImmutable('1991-02-03'),
        'family_size' => 4,
    ]))]);

    $cells = array_values(app(CaseImportReader::class)->read($path)->rows)[0];
    $keys = array_keys(CaseImportColumns::HEADERS);

    expect($cells[array_search('birth_date', $keys, true)])->toBeInstanceOf(DateTimeInterface::class)
        ->and($cells[array_search('family_size', $keys, true)])->toBe(4);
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
