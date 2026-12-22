<?php

use App\Enums\CaseImportType;
use App\Rules\ImportCorrectionsRule;
use App\Rules\ImportExclusionsRule;
use App\Services\Import\CaseStudies\CaseImportFileException;
use App\Services\Import\CaseStudies\CaseImportMode;
use App\Services\Import\CaseStudies\CaseImportSheet;
use App\Services\Import\CaseStudies\ImportCorrections;
use App\Services\Import\CaseStudies\ImportExclusions;
use Tests\Support\CaseImportWorkbook as Book;

/** A sheet of three rows (Excel rows 2 to 4) in the order of the template. */
function exclusionsSheet(): CaseImportSheet
{
    return new CaseImportSheet(Book::headers(), [
        2 => Book::row(['full_name' => 'اسم أول']),
        3 => Book::row(['full_name' => 'اسم ثان']),
        4 => Book::row(['full_name' => 'اسم ثالث']),
    ]);
}

/** @return bool whether the rule refused the decoded text */
function exclusionsRefused(string $json): bool
{
    $failed = false;

    (new ImportExclusionsRule)->validate('excluded_rows', ImportCorrectionsRule::decode($json), function () use (&$failed): void {
        $failed = true;
    });

    return $failed;
}

it('drops the excluded rows from the sheet and keeps the others with their row numbers', function () {
    $sheet = (new ImportExclusions([3]))->apply(exclusionsSheet());

    expect(array_keys($sheet->rows))->toBe([2, 4])
        ->and($sheet->rows[4])->toBe(exclusionsSheet()->rows[4])
        ->and($sheet->header)->toBe(Book::headers());
});

it('keeps the sheet as it is when nothing is excluded', function () {
    $sheet = exclusionsSheet();

    expect(ImportExclusions::none()->apply($sheet))->toBe($sheet);
});

it('refuses an excluded row the file does not have', function () {
    expect(fn () => (new ImportExclusions([9]))->apply(exclusionsSheet()))
        ->toThrow(CaseImportFileException::class, __('case_study_import.errors.exclusion_outside_file'));
});

it('refuses to leave no row at all', function () {
    expect(fn () => (new ImportExclusions([2, 3, 4]))->apply(exclusionsSheet()))
        ->toThrow(CaseImportFileException::class, __('case_study_import.errors.all_excluded'));
});

it('keeps the rows ascending and without repeats', function () {
    $exclusions = ImportExclusions::fromInput([4, 2, 4]);

    expect($exclusions->rows)->toBe([2, 4])
        ->and($exclusions->count())->toBe(2)
        ->and($exclusions->isEmpty())->toBeFalse()
        ->and(ImportExclusions::none()->isEmpty())->toBeTrue();
});

it('fingerprints the same rows the same way whatever order they come in, and others differently', function () {
    $one = ImportExclusions::fromInput([4, 2]);

    expect($one->digest())->toBe(ImportExclusions::fromInput([2, 4])->digest())->toMatch('/^[0-9a-f]{64}$/')
        ->and($one->digest())->not->toBe(ImportExclusions::fromInput([2])->digest())
        ->and($one->digest())->not->toBe(ImportExclusions::fromInput([2, 5])->digest())
        ->and(ImportExclusions::none()->digest())->toBe('');
});

it('binds the excluded rows into the import token', function () {
    $mode = new CaseImportMode(CaseImportType::Pending);
    $hash = str_repeat('a', 64);

    expect($mode->token($hash, null, ImportExclusions::fromInput([2])))->not->toBe($mode->token($hash))
        ->and($mode->token($hash, null, ImportExclusions::fromInput([2, 3])))->toBe($mode->token($hash, null, ImportExclusions::fromInput([3, 2])))
        ->and($mode->token($hash, ImportCorrections::none(), ImportExclusions::none()))->toBe($mode->token($hash));
});

it('accepts a list of unique data row numbers', function (string $json) {
    expect(exclusionsRefused($json))->toBeFalse();
})->with([
    'one row' => ['[2]'],
    'several rows' => ['[5,3,2000]'],
    'none' => ['[]'],
]);

it('refuses what is not a list of unique data row numbers', function (string $json) {
    expect(exclusionsRefused($json))->toBeTrue();
})->with([
    'not JSON' => ['[2,'],
    'a number' => ['5'],
    'the header row' => ['[1]'],
    'past the reader limit' => ['[2001]'],
    'a repeated row' => ['[2,2]'],
    'text' => ['["2"]'],
    'a decimal' => ['[2.5]'],
    'an object' => ['{"a":2}'],
    'a list of lists' => ['[[2],[3]]'],
    'an object among numbers' => ['[2,{"a":1}]'],
    'too many rows' => [json_encode(range(2, 502))],
]);
