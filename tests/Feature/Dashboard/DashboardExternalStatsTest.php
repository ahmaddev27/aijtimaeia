<?php

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\User;
use App\Services\Reports\DashboardStatsCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Cache::flush();
    $this->travelTo('2026-03-15 10:00:00');
});
afterEach(fn () => FakeViteManifest::remove());

function externalDisbursed(Currency $currency, string $amount, string $at): ExternalCase
{
    return ExternalCase::factory()->disbursed()->create(['currency' => $currency, 'amount' => $amount, 'disbursed_at' => $at]);
}

it('counts humanitarian cases per stage and keeps a total for each currency, never summed together', function () {
    ExternalCase::factory()->count(2)->create();
    ExternalCase::factory()->status(ExternalCaseStatus::InBatch)->create();
    externalDisbursed(Currency::Usd, '100.50', '2026-03-02 09:00:00');
    externalDisbursed(Currency::Usd, '49.50', '2026-03-10 09:00:00');
    externalDisbursed(Currency::Ils, '300.00', '2026-03-05 09:00:00');
    externalDisbursed(Currency::Usd, '999.00', '2026-02-10 09:00:00');
    ExternalCase::factory()->rejected()->create(['rejected_at' => '2026-03-04 09:00:00']);
    ExternalCase::factory()->rejected()->create(['rejected_at' => '2026-02-04 09:00:00']);

    $external = app(DashboardStatsCalculator::class)->compute()['external'];

    expect($external['disbursed_month'])->toBe(['USD' => '150.00', 'ILS' => '300.00'])
        ->and($external['rejected_month'])->toBe(1)
        ->and($external['by_status'])->toBe([
            'pending_governorate' => 2, 'governorate_approved' => 0, 'governorate_declined' => 0,
            'in_batch' => 1, 'disbursed' => 4, 'rejected' => 2,
        ]);
});

it('keeps the structure numbers free of humanitarian cases', function () {
    externalDisbursed(Currency::Usd, '100.00', '2026-03-02 09:00:00');
    ExternalCase::factory()->rejected()->create(['rejected_at' => '2026-03-04 09:00:00']);

    $stats = app(DashboardStatsCalculator::class)->compute();

    expect($stats['disbursed_month'])->toBe(['USD' => '0.00', 'ILS' => '0.00'])->and($stats['rejected_month'])->toBe(0);
});

it('sends the humanitarian section only to a user who reaches every governorate', function () {
    ExternalCase::factory()->create();
    $user = fn (string ...$permissions): User => tap(User::factory()->create(), function (User $user) use ($permissions) {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
        $user->givePermissionTo($permissions);
    });

    $this->actingAs($user('reports.view'))->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page->missing('stats.stats.external'));
    $this->actingAs($user('reports.view', 'external_cases.all_governorates'))->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('stats.stats.external.by_status.pending_governorate', 1)->has('stats.stats.external.disbursed_month'));
});
