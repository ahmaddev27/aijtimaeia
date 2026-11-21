<?php

use App\Enums\RoleSource;
use App\Services\Import\DiscoveryReport;
use App\Services\Import\ImportSheetException;
use App\Services\Import\MappedRow;
use App\Services\Import\SheetReader;
use Tests\Support\ImportFixtures\FakeWorkbookFactory;

beforeEach(function () {
    $this->factory = new FakeWorkbookFactory;
    $this->reader = app(SheetReader::class);
});

afterEach(function () {
    $this->factory->cleanup();
});

/** @return list<MappedRow> */
function readAll(SheetReader $reader, string $path, RoleSource $source, ?DiscoveryReport $report = null): array
{
    return iterator_to_array($reader->read($path, $source, $report), false);
}

it('reads the main file with Excel row numbers and every hard case', function () {
    $report = new DiscoveryReport;
    $rows = readAll($this->reader, $this->factory->mainWorkbook(30), RoleSource::Main, $report);

    expect($rows)->toHaveCount(39)
        ->and($rows[0]->rowNumber)->toBe(2)
        ->and($rows[38]->rowNumber)->toBe(40)
        ->and($report->sheets()[0]['header_row'])->toBe(1)
        ->and($report->sheets()[0]['rows'])->toBe(39)
        ->and($rows[0]->fields['is_verified'])->toBeTrue()
        ->and($rows[1]->fields['is_verified'])->toBeFalse()
        ->and($rows[0]->fields['phone_secondary'])->not->toBeNull()
        ->and(array_keys($rows[0]->cells))->toContain('م', 'الاسم', 'الهوية');
});

it('keeps duplicate ids and bad ids as separate rows with distinct hashes', function () {
    $rows = readAll($this->reader, $this->factory->mainWorkbook(3), RoleSource::Main);
    $hashes = array_map(fn (MappedRow $r) => $r->rowHash, $rows);

    expect(array_unique($hashes))->toHaveCount(count($hashes));
});

it('resolves the allowance committee column that has no title', function () {
    $report = new DiscoveryReport;
    $rows = readAll($this->reader, $this->factory->allowanceWorkbook(25), RoleSource::Allowance, $report);

    expect($rows)->toHaveCount(25)
        ->and($rows[0]->fields['committee'])->toStartWith('لجنة')
        ->and($rows[0]->cells)->toHaveKey('col_5')
        ->and($report->sheets()[0]['by_content'])->toBe(['committee']);
});

it('reads all 21 leadership sheets with the right header rows and phone columns', function () {
    $report = new DiscoveryReport;
    $rows = readAll($this->reader, $this->factory->leadershipWorkbook(6), RoleSource::Leadership, $report);
    $sheets = collect($report->sheets())->keyBy('sheet');

    expect($sheets)->toHaveCount(21)
        ->and($rows)->toHaveCount(21 * 6)
        ->and($sheets['كلي']['header_row'])->toBe(1)
        ->and($sheets['لجنة 1']['header_row'])->toBe(2)
        ->and($sheets['لجنة 2']['header_row'])->toBe(3)
        ->and($sheets->every(fn (array $s) => in_array('phone_primary', [...$s['by_header'], ...$s['by_content']], true)))->toBeTrue()
        ->and($sheets['لجنة 3']['by_header'])->toContain('phone_primary')
        ->and($sheets['لجنة 1']['by_content'])->toBe(['phone_primary'])
        ->and($sheets['لجنة 2']['by_content'])->toBe(['phone_primary'])
        ->and($report->totalRows())->toBe(21 * 6);
});

it('assigns the committee and both organisational titles in the leadership file', function () {
    $rows = collect(readAll($this->reader, $this->factory->leadershipWorkbook(2), RoleSource::Leadership));

    $total = $rows->firstWhere('sheet', 'كلي');
    $committee = $rows->firstWhere('sheet', 'لجنة 3');

    expect($total->fields['committee'])->toBeNull()
        ->and($total->fields['org_title_2'])->toBe('عضو')
        ->and($committee->fields['committee'])->toBe('لجنة 3')
        ->and($committee->fields['gender'])->toBeIn(['male', 'female']);
});

it('prints discovery lines with counts and field names only', function () {
    $report = new DiscoveryReport;
    readAll($this->reader, $this->factory->mainWorkbook(2), RoleSource::Main, $report);

    expect($report->lines()[0])->toMatch('/^sheet=\S+ header_row=1 by_header=\[.*name.*\] by_content=\[\] rows=\d+$/u');
});

it('fails with a clear error on a sheet with no header', function () {
    $path = $this->factory->write('nohdr', ['ورقة' => [['a', 'b'], ['c', 'd']]]);

    readAll($this->reader, $path, RoleSource::Main);
})->throws(ImportSheetException::class, 'ورقة');

it('skips a sheet with no data after the header and warns', function () {
    $path = $this->factory->write('empty', [
        'فارغة' => [['الاسم', 'الهوية']],
        'ممتلئة' => [['الاسم', 'الهوية'], ['شخص تجريبي', '']],
    ]);
    $report = new DiscoveryReport;

    $rows = readAll($this->reader, $path, RoleSource::Main, $report);

    expect($rows)->toHaveCount(1)
        ->and($report->warnings())->toContain('sheet_empty sheet=فارغة');
});

it('reports an unreadable file without leaking its path', function () {
    readAll($this->reader, sys_get_temp_dir().'/missing-'.uniqid().'.xlsx', RoleSource::Main);
})->throws(ImportSheetException::class);
