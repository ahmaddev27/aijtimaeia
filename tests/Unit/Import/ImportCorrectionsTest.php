<?php

use App\Rules\ImportCorrectionsRule;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportSheet;
use App\Services\Import\CaseStudies\ImportCorrections;
use Tests\Support\CaseImportWorkbook as Book;

/** A sheet of two rows (Excel rows 2 and 3) in the order of the template. */
function correctionsSheet(?array $header = null): CaseImportSheet
{
    return new CaseImportSheet($header ?? Book::headers(), [
        2 => Book::row(['full_name' => 'اسم أول', 'governorate' => 'مكان خاطئ']),
        3 => Book::row(['full_name' => 'اسم ثان', 'governorate' => Book::GOVERNORATE]),
    ]);
}

it('lays the corrected cells over the sheet and leaves every other cell as it was', function () {
    $governorate = array_search('governorate', CaseImportColumns::TEMPLATE, true);
    $name = array_search('full_name', CaseImportColumns::TEMPLATE, true);

    $sheet = (new ImportCorrections([2 => ['governorate' => Book::GOVERNORATE]]))->apply(correctionsSheet());

    expect($sheet->rows[2][$governorate])->toBe(Book::GOVERNORATE)
        ->and($sheet->rows[2][$name])->toBe('اسم أول')
        ->and($sheet->rows[3])->toBe(correctionsSheet()->rows[3])
        ->and($sheet->header)->toBe(Book::headers());
});

it('empties a cell when the correction is null', function () {
    $name = array_search('full_name', CaseImportColumns::TEMPLATE, true);

    $sheet = (new ImportCorrections([3 => ['full_name' => null]]))->apply(correctionsSheet());

    expect($sheet->rows[3][$name])->toBeNull();
});

it('finds the column by its header wherever the file puts it', function () {
    $reversed = array_reverse(Book::headers());
    $sheet = new CaseImportSheet($reversed, [2 => array_reverse(Book::row(['full_name' => 'اسم أول']))]);
    $name = array_search('full_name', array_reverse(CaseImportColumns::TEMPLATE), true);

    $fixed = (new ImportCorrections([2 => ['full_name' => 'اسم مصحح']]))->apply($sheet);

    expect($fixed->rows[2][$name])->toBe('اسم مصحح');
});

it('keeps the sheet as it is when there is nothing to correct', function () {
    $sheet = correctionsSheet();

    expect(ImportCorrections::none()->apply($sheet))->toBe($sheet);
});

it('refuses a correction for a row the file does not have', function () {
    expect(fn () => (new ImportCorrections([9 => ['full_name' => 'اسم']]))->apply(correctionsSheet()))
        ->toThrow(CaseImportFileException::class, __('case_study_import.errors.correction_outside_file'));
});

it('refuses a correction for a column the header of the file does not have', function () {
    $header = array_values(array_diff(Book::headers(), [CaseImportColumns::HEADERS['phone_primary']]));

    expect(fn () => (new ImportCorrections([2 => ['phone_primary' => '0590000000']]))->apply(correctionsSheet($header))) // @fake-pii
        ->toThrow(CaseImportFileException::class);
});

it('fingerprints the same corrections the same way whatever order they come in', function () {
    $one = ImportCorrections::fromInput([3 => ['gender' => 'ذكر', 'full_name' => 'اسم'], 2 => ['governorate' => 'مكان']]);
    $other = ImportCorrections::fromInput([2 => ['governorate' => 'مكان'], 3 => ['full_name' => 'اسم', 'gender' => 'ذكر']]);

    expect($one->digest())->toBe($other->digest())->toMatch('/^[0-9a-f]{64}$/');
});

it('fingerprints other corrections differently and no corrections as nothing', function () {
    $base = ImportCorrections::fromInput([2 => ['governorate' => 'مكان']]);

    expect($base->digest())->not->toBe(ImportCorrections::fromInput([2 => ['governorate' => 'مكان آخر']])->digest())
        ->and($base->digest())->not->toBe(ImportCorrections::fromInput([3 => ['governorate' => 'مكان']])->digest())
        ->and($base->digest())->not->toBe(ImportCorrections::fromInput([2 => ['governorate' => null]])->digest())
        ->and(ImportCorrections::none()->digest())->toBe('');
});

it('counts the corrected cells and rows and lists them with their headers', function () {
    $corrections = ImportCorrections::fromInput([3 => ['gender' => 'ذكر', 'full_name' => 'اسم'], 2 => ['governorate' => 'مكان']]);

    expect($corrections->rowCount())->toBe(2)
        ->and($corrections->cellCount())->toBe(3)
        ->and($corrections->cells())->toBe([
            ['row' => 2, 'key' => 'governorate', 'column' => 'المحافظة', 'value' => 'مكان'],
            ['row' => 3, 'key' => 'full_name', 'column' => 'الاسم الرباعي', 'value' => 'اسم'],
            ['row' => 3, 'key' => 'gender', 'column' => 'الجنس', 'value' => 'ذكر'],
        ])
        ->and(ImportCorrections::none()->cells())->toBe([]);
});

it('reads a value that is not text as an empty cell', function () {
    expect(ImportCorrections::fromInput([2 => ['amount' => 5]])->rows)->toBe([2 => ['amount' => null]]);
});

it('refuses a correction text that is not valid UTF-8 instead of failing later', function () {
    $failed = false;

    (new ImportCorrectionsRule(['full_name']))->validate('corrections', [2 => ['full_name' => "\xB1\x31"]], function () use (&$failed): void {
        $failed = true;
    });

    expect($failed)->toBeTrue();
});

it('reads the JSON field and turns anything else into a refusal', function () {
    expect(ImportCorrectionsRule::decode(null))->toBeNull()
        ->and(ImportCorrectionsRule::decode(''))->toBeNull()
        ->and(ImportCorrectionsRule::decode('{"2":{"full_name":"x"}}'))->toBe([2 => ['full_name' => 'x']])
        ->and(ImportCorrectionsRule::decode('[[[[[1]]]]]'))->toBeFalse()
        ->and(ImportCorrectionsRule::decode('nope'))->toBeFalse()
        ->and(ImportCorrectionsRule::decode(['2' => []]))->toBeFalse();
});
