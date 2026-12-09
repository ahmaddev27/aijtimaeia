<?php

use App\Enums\AuditLogName;
use App\Enums\BudgetEntryKind;
use App\Enums\Currency;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->alphaKey = 'g'.$this->alpha->id;
    $this->northKey = 'g'.$this->north->id;
    $this->central = 'f'.Kit::fund(Kit::CENTRAL)->id;
    $this->manager = Kit::user('budgets.view', 'budgets.manage');
});

afterEach(fn () => FakeViteManifest::remove());

/**
 * @param  array<string, string>  $amounts
 * @param  array<string, mixed>  $override
 */
function monthlyBody(array $amounts, ?string $note = null, array $override = []): array
{
    return ['year' => 2026, 'month' => 3, 'currency' => 'ILS', 'amounts' => $amounts, 'note' => $note, ...$override];
}

it('serves the grid of a month: every line with the monthly amount it holds now', function () {
    Kit::monthly(Kit::governorateLine($this->alpha->id), Currency::Ils, '1000.00', '2026-03');
    Kit::monthly(Kit::governorateLine($this->alpha->id), Currency::Ils, '-100.00', '2026-03');
    Kit::monthly(Kit::governorateLine($this->north->id), Currency::Usd, '55.00', '2026-03');

    $this->actingAs($this->manager)->get(route('budgets.monthly.edit', ['year' => 2026, 'month' => 3, 'currency' => 'ILS']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('budgets/monthly')
            ->where('period.month_name', 'مارس')
            ->where('period.currency_label', 'شيكل')
            ->has('options.months', 12)
            ->where('grid.0', ['key' => $this->alphaKey, 'name' => $this->alpha->name, 'monthly' => '900.00'])
            ->where('grid.1', ['key' => $this->northKey, 'name' => $this->north->name, 'monthly' => '0.00'])
            ->where('grid.2.key', $this->central)
            ->has('grid', 4));
});

it('writes a first amount as a monthly line of the month, with no note needed, and audits it', function () {
    $this->actingAs($this->manager)->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '1000.00', $this->central => '300']))
        ->assertRedirect(route('budgets.monthly.edit', ['year' => 2026, 'month' => 3, 'currency' => 'ILS']))
        ->assertSessionHas('status', __('budgets.status.month_saved'));

    $lines = GovernorateBudgetEntry::query()->orderBy('id')->get();
    expect($lines)->toHaveCount(2)
        ->and($lines[0]->governorate_id)->toBe($this->alpha->id)
        ->and($lines[0]->kind)->toBe(BudgetEntryKind::Monthly)
        ->and($lines[0]->budget_month->toDateString())->toBe('2026-03-01')
        ->and($lines[0]->amount)->toBe('1000.00')
        ->and($lines[0]->created_by)->toBe($this->manager->id)
        ->and($lines[1]->budget_fund_id)->toBe(Kit::fund(Kit::CENTRAL)->id)
        ->and($lines[1]->amount)->toBe('300.00');

    $audit = Activity::query()->where('log_name', AuditLogName::Budget->value)->sole();
    expect($audit->event)->toBe('created')->and($audit->causer_id)->toBe($this->manager->id)
        ->and($audit->properties['currency'])->toBe('ILS')
        ->and($audit->properties['lines'])->toHaveCount(2);
});

it('writes nothing, and audits nothing, for lines that did not change', function () {
    $body = monthlyBody([$this->alphaKey => '1000.00', $this->northKey => '0.00']);
    $this->actingAs($this->manager)->put(route('budgets.monthly.update'), $body)->assertSessionHasNoErrors();
    expect(GovernorateBudgetEntry::query()->count())->toBe(1);

    $this->put(route('budgets.monthly.update'), $body)->assertSessionHasNoErrors();

    expect(GovernorateBudgetEntry::query()->count())->toBe(1)
        ->and(Activity::query()->where('log_name', AuditLogName::Budget->value)->count())->toBe(1);
});

it('writes the difference as a new line when an entered amount changes, and needs a note for it', function () {
    Kit::monthly(Kit::governorateLine($this->alpha->id), Currency::Ils, '1000.00', '2026-03');
    $this->actingAs($this->manager);

    $this->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '900.00']))->assertSessionHasErrors('note');
    $this->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '900.00'], '  '))->assertSessionHasErrors('note');
    expect(GovernorateBudgetEntry::query()->count())->toBe(1);

    $this->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '900.00'], 'خفض الموازنة'))->assertSessionHasNoErrors();
    $this->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '1200.00'], 'رفع الموازنة'))->assertSessionHasNoErrors();

    $lines = GovernorateBudgetEntry::query()->orderBy('id')->get();
    expect($lines->pluck('amount')->all())->toBe(['1000.00', '-100.00', '300.00'])
        ->and($lines->pluck('note')->all())->toBe([null, 'خفض الموازنة', 'رفع الموازنة'])
        ->and($lines->pluck('kind')->unique()->all())->toBe([BudgetEntryKind::Monthly]);
});

it('needs no note to fill a line that had no amount yet, even next to a changed one', function () {
    Kit::monthly(Kit::governorateLine($this->alpha->id), Currency::Ils, '1000.00', '2026-03');

    $this->actingAs($this->manager)->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '1000.00', $this->northKey => '40.00']))
        ->assertSessionHasNoErrors();

    expect(GovernorateBudgetEntry::query()->where('governorate_id', $this->north->id)->sole()->amount)->toBe('40.00');
});

it('keeps two currencies apart', function () {
    Kit::monthly(Kit::governorateLine($this->alpha->id), Currency::Usd, '70.00', '2026-03');

    $this->actingAs($this->manager)->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '500.00']))->assertSessionHasNoErrors();

    expect(GovernorateBudgetEntry::query()->where('currency', 'USD')->count())->toBe(1)
        ->and(GovernorateBudgetEntry::query()->where('currency', 'ILS')->sole()->amount)->toBe('500.00');
});

it('rejects a line that is not in the grid and writes nothing at all', function () {
    $this->actingAs($this->manager)->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '10.00', 'g999999' => '5.00']))
        ->assertSessionHasErrors('amounts');

    expect(GovernorateBudgetEntry::query()->count())->toBe(0);
});

it('refuses a bad body', function (array $override, string $field) {
    $this->actingAs($this->manager)->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '10.00'], null, $override))->assertSessionHasErrors($field);

    expect(GovernorateBudgetEntry::query()->count())->toBe(0);
})->with([
    'negative amount' => [['amounts' => ['g1' => '-5.00']], 'amounts.g1'],
    'three decimals' => [['amounts' => ['g1' => '5.001']], 'amounts.g1'],
    'no amounts' => [['amounts' => []], 'amounts'],
    'month 13' => [['month' => 13], 'month'],
    'unknown currency' => [['currency' => 'EUR'], 'currency'],
    'long note' => [['note' => str_repeat('م', 501)], 'note'],
]);

it('answers 403 without budgets.manage, on the page and on the save', function () {
    $this->actingAs(Kit::user('budgets.view'))->get(route('budgets.monthly.edit'))->assertForbidden();
    $this->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '10.00']))->assertForbidden();

    expect(GovernorateBudgetEntry::query()->count())->toBe(0);
});

it('refuses a save while another manager holds the same month and currency, with no 500', function () {
    $lock = Cache::lock('budget-month:2026-03-01:ILS', 30);
    expect($lock->get())->toBeTrue();

    $this->actingAs($this->manager)->put(route('budgets.monthly.update'), monthlyBody([$this->alphaKey => '10.00']))
        ->assertSessionHasErrors(['amounts' => __('budgets.errors.month_busy')]);

    $lock->release();
    expect(GovernorateBudgetEntry::query()->count())->toBe(0);
});
