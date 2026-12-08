<?php

use App\Enums\Currency;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BudgetTestKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    RateLimiter::clear('export');
    $this->gaza = Governorate::factory()->create();
});

/** @return list<list<string>> the data rows of the first sheet (below the heading row) */
function budgetSheet(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'bdg');
    file_put_contents($path, $xlsx);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = array_map('strval', $row->toArray());
        }
        break;
    }
    $reader->close();
    unlink($path);

    return $rows;
}

it('exports the report to Excel as the page shows it, with a total row per currency', function () {
    Kit::entry($this->gaza->id, Currency::Usd, '1000.00', '2026-02-10');
    Kit::study($this->gaza->id, Currency::Usd, '200.00', '2026-02-12 09:00:00');
    Kit::external($this->gaza->id, Currency::Usd, '50.25', '2026-02-13 09:00:00');
    Kit::study($this->gaza->id, Currency::Ils, '80.00', '2026-02-14 09:00:00');
    $user = Kit::user('budgets.view', 'reports.export');

    $response = $this->actingAs($user)->get(route('exports.download', ['type' => 'budget_report', 'from' => '2026-02-01', 'to' => '2026-02-28']));
    $rows = budgetSheet($response->streamedContent());

    $response->assertOk();
    expect($rows[0])->toBe(['المحافظة', 'العملة', 'المخصص', 'المصروف (دراسات الحالة)', 'المصروف (الحالات الإنسانية)', 'إجمالي المصروف', 'المتبقي'])
        ->and(array_slice($rows, 1))->toBe([
            [$this->gaza->name, 'دولار', '1000.00', '200.00', '50.25', '250.25', '749.75'],
            [$this->gaza->name, 'شيكل', '0.00', '80.00', '0.00', '80.00', '-80.00'],
            ['الإجمالي', 'دولار', '1000.00', '200.00', '50.25', '250.25', '749.75'],
            ['الإجمالي', 'شيكل', '0.00', '80.00', '0.00', '80.00', '-80.00'],
        ]);
});

it('exports the cumulative figures when no period is given, and audits the export', function () {
    Kit::entry($this->gaza->id, Currency::Usd, '300.00', '2025-01-01');
    $user = Kit::user('budgets.view', 'reports.export');

    // The export is audited once the stream has been sent, so the body is read first.
    $this->actingAs($user)->get(route('exports.download', ['type' => 'budget_report']))->assertOk()->streamedContent();

    $row = Activity::query()->where('log_name', 'export')->sole();
    expect($row->causer_id)->toBe($user->id)
        ->and($row->properties['type'])->toBe('budget_report')
        ->and($row->properties['format'])->toBe('xlsx')
        ->and($row->properties['filter_keys'])->toBe([]);
});

it('streams a PDF', function () {
    Kit::entry($this->gaza->id, Currency::Usd, '300.00');
    $user = Kit::user('budgets.view', 'reports.export');

    $response = $this->actingAs($user)->get(route('exports.download', ['type' => 'budget_report', 'format' => 'pdf']));

    $response->assertOk();
    expect(str_starts_with($response->streamedContent(), '%PDF'))->toBeTrue();
});

it('answers 403 without budgets.view or without reports.export', function (array $permissions) {
    $this->actingAs(Kit::user(...$permissions))->get(route('exports.download', ['type' => 'budget_report']))->assertForbidden();
})->with([[['budgets.view']], [['reports.export']], [['reports.view', 'budgets.manage']]]);

it('refuses an inverted period', function () {
    $this->actingAs(Kit::user('budgets.view', 'reports.export'))
        ->getJson(route('exports.download', ['type' => 'budget_report', 'from' => '2026-03-01', 'to' => '2026-02-01']))
        ->assertStatus(422)->assertJsonValidationErrors('to');
});
