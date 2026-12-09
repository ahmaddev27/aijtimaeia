<?php

use App\Enums\AuditLogName;
use App\Enums\BudgetEntryKind;
use App\Enums\Currency;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    $this->alpha = Governorate::factory()->create();
    $this->manager = Kit::user('budgets.view', 'budgets.manage');
    $this->alphaLine = Kit::governorateLine($this->alpha->id);
});

afterEach(fn () => FakeViteManifest::remove());

/** @param  array<string, mixed>  $override */
function entryBody(array $override = []): array
{
    return ['currency' => 'USD', 'amount' => '1500.50', 'entry_date' => '2026-01-15', 'note' => null, ...$override];
}

it('adds an extra balance to the month of its date with its currency, author and audit entry', function () {
    $url = route('budgets.governorates.show', $this->alpha);

    $this->actingAs($this->manager)->from($url)->post(route('budgets.entries.store', $this->alpha), entryBody(['note' => 'دعم إضافي']))
        ->assertRedirect($url)
        ->assertSessionHas('status', __('budgets.status.saved'));

    $entry = GovernorateBudgetEntry::query()->sole();
    expect($entry->governorate_id)->toBe($this->alpha->id)
        ->and($entry->budget_fund_id)->toBeNull()
        ->and($entry->kind)->toBe(BudgetEntryKind::Extra)
        ->and($entry->budget_month->toDateString())->toBe('2026-01-01')
        ->and($entry->currency)->toBe(Currency::Usd)
        ->and($entry->amount)->toBe('1500.50')
        ->and($entry->created_by)->toBe($this->manager->id);

    $row = Activity::query()->where('log_name', AuditLogName::Budget->value)->sole();
    expect($row->event)->toBe('created')
        ->and($row->subject_id)->toBe($entry->id)
        ->and($row->causer_id)->toBe($this->manager->id);
});

it('adds an extra balance to a fund', function () {
    $fund = Kit::fund(Kit::CENTRAL);

    $this->actingAs($this->manager)->post(route('budgets.funds.entries.store', $fund), entryBody(['amount' => '75.00', 'entry_date' => '2026-02-03']))
        ->assertSessionHasNoErrors();

    $entry = GovernorateBudgetEntry::query()->sole();
    expect($entry->budget_fund_id)->toBe($fund->id)
        ->and($entry->governorate_id)->toBeNull()
        ->and($entry->kind)->toBe(BudgetEntryKind::Extra)
        ->and($entry->budget_month->toDateString())->toBe('2026-02-01');
});

it('needs a note for a correction and stores it as a negative extra amount', function () {
    $this->actingAs($this->manager);

    $this->post(route('budgets.entries.store', $this->alpha), entryBody(['amount' => '-200.00']))->assertSessionHasErrors('note');
    $this->post(route('budgets.entries.store', $this->alpha), entryBody(['amount' => '-200.00', 'note' => '   ']))->assertSessionHasErrors('note');
    expect(GovernorateBudgetEntry::query()->count())->toBe(0);

    $this->post(route('budgets.entries.store', $this->alpha), entryBody(['amount' => '-200', 'note' => 'تخصيص مكرر']))->assertSessionHasNoErrors();

    $entry = GovernorateBudgetEntry::query()->sole();
    expect($entry->amount)->toBe('-200.00')->and($entry->note)->toBe('تخصيص مكرر')->and($entry->kind)->toBe(BudgetEntryKind::Extra);
});

it('refuses a bad entry', function (array $override, string $field) {
    $this->actingAs($this->manager)->post(route('budgets.entries.store', $this->alpha), entryBody($override))->assertSessionHasErrors($field);

    expect(GovernorateBudgetEntry::query()->count())->toBe(0);
})->with([
    'zero amount' => [['amount' => '0.00'], 'amount'],
    'three decimals' => [['amount' => '10.001'], 'amount'],
    'not a number' => [['amount' => 'abc'], 'amount'],
    'too many digits' => [['amount' => '12345678901.00'], 'amount'],
    'no currency' => [['currency' => ''], 'currency'],
    'unknown currency' => [['currency' => 'EUR'], 'currency'],
    'future date' => [['entry_date' => '2999-01-01'], 'entry_date'],
    'bad date' => [['entry_date' => '15-01-2026'], 'entry_date'],
    'long note' => [['note' => str_repeat('م', 501)], 'note'],
]);

it('is append-only: no route changes or deletes a line, and a line refuses both in code', function () {
    $entry = Kit::extra($this->alphaLine, Currency::Usd, '10.00');

    $this->actingAs($this->manager);
    foreach ([route('budgets.entries.store', $this->alpha), route('budgets.funds.entries.store', Kit::fund(Kit::CENTRAL))] as $url) {
        $this->put($url, entryBody())->assertStatus(405);
        $this->patch($url, entryBody())->assertStatus(405);
        $this->delete($url)->assertStatus(405);
    }

    $writes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'budgets.') && array_intersect($route->methods(), ['DELETE']) !== []);
    expect($writes)->toHaveCount(0)
        ->and(fn () => $entry->update(['amount' => '99.00']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(GovernorateBudgetEntry::query()->sole()->amount)->toBe('10.00');
});

it('answers 404 for a governorate or a fund that does not exist', function () {
    $this->actingAs($this->manager)->get(route('budgets.governorates.show', 999999))->assertNotFound();
    $this->get(route('budgets.funds.show', 999999))->assertNotFound();
    $this->post(route('budgets.entries.store', 999999), entryBody())->assertNotFound();
    $this->post(route('budgets.funds.entries.store', 999999), entryBody())->assertNotFound();

    expect(GovernorateBudgetEntry::query()->count())->toBe(0);
});

it('shows the line page of a governorate: its figures of this month and its ledger, a page at a time', function () {
    $this->travelTo('2026-03-15 10:00:00');
    Kit::monthly($this->alphaLine, Currency::Ils, '1000.00', '2026-03');
    Kit::study($this->alpha->id, Currency::Ils, '25.00', '2026-03-05 09:00:00');
    foreach (range(1, 26) as $amount) {
        Kit::extra($this->alphaLine, Currency::Ils, $amount.'.00', '2026-02');
    }

    $this->actingAs($this->manager)->get(route('budgets.governorates.show', $this->alpha))
        ->assertInertia(fn (Assert $page) => $page
            ->component('budgets/governorate')
            ->where('line', ['kind' => 'governorate', 'id' => $this->alpha->id, 'name' => $this->alpha->name])
            ->where('month', ['year' => 2026, 'month' => 3, 'name' => 'مارس'])
            ->where('figures.1.currency', 'ILS')
            ->where('figures.1.spent', '25.00')
            ->where('figures.1.monthly', '1000.00')
            // 26 extra lines of 1..26 sit in February: 351.00 carried.
            ->where('figures.1.carried', '351.00')
            ->where('figures.1.remaining', '1326.00')
            ->where('figures.0.currency', 'USD')
            ->where('figures.0.remaining', '0.00')
            ->where('entries.meta.total', 27)
            ->where('entries.meta.last_page', 2)
            ->has('entries.data', 25)
            // Newest entry date first: the March monthly line, then the February extras.
            ->where('entries.data.0.kind', 'monthly')
            ->where('entries.data.0.month_label', 'مارس 2026')
            ->where('entries.data.1.kind', 'extra')
            ->where('entries.data.1.month_label', 'فبراير 2026')
            ->where('canManage', true));

    $this->get(route('budgets.governorates.show', [$this->alpha, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 2));
});

it('shows the line page of a fund', function () {
    $this->travelTo('2026-03-15 10:00:00');
    $fund = Kit::fund(Kit::EMERGENCY);
    Kit::monthly(Kit::fundLine(Kit::EMERGENCY), Currency::Usd, '300.00', '2026-03');
    Kit::extra(Kit::fundLine(Kit::EMERGENCY), Currency::Usd, '-50.00', '2026-03', 'تصحيح');
    Kit::study($this->alpha->id, Currency::Usd, '20.00', '2026-03-05 09:00:00', $fund->id);
    Kit::monthly($this->alphaLine, Currency::Usd, '999.00', '2026-03');

    $this->actingAs($this->manager)->get(route('budgets.funds.show', $fund))
        ->assertInertia(fn (Assert $page) => $page
            ->component('budgets/governorate')
            ->where('line', ['kind' => 'fund', 'id' => $fund->id, 'name' => Kit::EMERGENCY])
            ->where('figures.0.spent', '20.00')
            ->where('figures.0.extra', '-50.00')
            ->where('figures.0.remaining', '230.00')
            ->has('entries.data', 2)
            ->where('entries.data.0.is_correction', true)
            ->where('entries.data.1.is_correction', false));
});

it('lets a viewer read the ledger but not add to it', function () {
    $viewer = Kit::user('budgets.view');

    $this->actingAs($viewer)->get(route('budgets.governorates.show', $this->alpha))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->get(route('budgets.funds.show', Kit::fund(Kit::CENTRAL)))->assertOk();
    $this->post(route('budgets.entries.store', $this->alpha), entryBody())->assertForbidden();
    $this->post(route('budgets.funds.entries.store', Kit::fund(Kit::CENTRAL)), entryBody())->assertForbidden();

    expect(GovernorateBudgetEntry::query()->count())->toBe(0);
});

it('answers 403 on the pages without budgets.view and on the writes without budgets.manage', function () {
    $this->actingAs(Kit::user('budgets.manage'))->get(route('budgets.governorates.show', $this->alpha))->assertForbidden();
    $this->get(route('budgets.funds.show', Kit::fund(Kit::CENTRAL)))->assertForbidden();
    $this->flushSession();
    $this->actingAs(Kit::user('reports.view'))->post(route('budgets.entries.store', $this->alpha), entryBody())->assertForbidden();
});
