<?php

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    RateLimiter::clear('export');
    FakeViteManifest::install();
});

afterEach(fn () => FakeViteManifest::remove());

it('walks a budget from the allocation, through a disbursement and its card warning, to the report, a correction and the export', function () {
    $gaza = Governorate::factory()->create();
    $user = Kit::user('budgets.view', 'budgets.manage', 'reports.export', 'disbursements.view', 'disbursements.approve');
    $user->update(['governorate_id' => $gaza->id]);
    $this->actingAs($user);

    $this->post(route('budgets.entries.store', $gaza), ['currency' => 'USD', 'amount' => '300.00', 'entry_date' => '2026-01-15', 'note' => null])
        ->assertSessionHasNoErrors();

    $first = CaseStudy::factory()->create(['governorate_id' => $gaza->id, 'amount' => '100.00', 'currency' => Currency::Usd]);
    $this->post(route('disbursements.approve', $first), ['amount' => '100.00', 'currency' => 'USD'])->assertSessionHasNoErrors();

    // 200.00 is left, so a 250.00 letter shows the warning but is still allowed.
    $second = CaseStudy::factory()->create(['governorate_id' => $gaza->id, 'amount' => '250.00', 'currency' => Currency::Usd]);
    $this->get(route('disbursements.show', $second))
        ->assertInertia(fn (Assert $page) => $page
            ->where('card.budget.warning', fn ($warning) => str_contains((string) $warning, '200.00 دولار'))
            ->where('card.actions.approve', true));

    $this->get(route('budgets.index'))->assertInertia(fn (Assert $page) => $page
        ->where('report.rows.0.allocated', '300.00')
        ->where('report.rows.0.spent', '100.00')
        ->where('report.rows.0.remaining', '200.00')
        ->where('report.totals.0.remaining', '200.00'));

    $this->post(route('budgets.entries.store', $gaza), ['currency' => 'USD', 'amount' => '-50.00', 'entry_date' => '2026-01-16', 'note' => 'تصحيح مبلغ مكرر'])
        ->assertSessionHasNoErrors();
    expect(GovernorateBudgetEntry::query()->count())->toBe(2);

    $this->get(route('budgets.governorates.show', $gaza))->assertInertia(fn (Assert $page) => $page
        ->where('figures.0.remaining', '150.00')
        ->where('entries.meta.total', 2)
        ->where('entries.data.0.is_correction', true));

    // The export is audited once the stream has been sent, so the body is read first.
    $this->get(route('exports.download', ['type' => 'budget_report']))->assertOk()->streamedContent();
    expect(Activity::query()->where('log_name', 'export')->count())->toBe(1);
});
