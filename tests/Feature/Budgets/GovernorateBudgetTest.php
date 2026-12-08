<?php

use App\Enums\AuditLogName;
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
    $this->gaza = Governorate::factory()->create();
    $this->manager = Kit::user('budgets.view', 'budgets.manage');
});

afterEach(fn () => FakeViteManifest::remove());

/** @param  array<string, mixed>  $override */
function entryBody(array $override = []): array
{
    return ['currency' => 'USD', 'amount' => '1500.50', 'entry_date' => '2026-01-15', 'note' => null, ...$override];
}

it('adds an allocation with its currency, date and author, and audits it', function () {
    $this->actingAs($this->manager)->from(route('budgets.governorates.show', $this->gaza))->post(route('budgets.entries.store', $this->gaza), entryBody(['note' => 'مخصص الربع الأول']))
        ->assertRedirect(route('budgets.governorates.show', $this->gaza))
        ->assertSessionHas('status', __('budgets.status.saved'));

    $entry = GovernorateBudgetEntry::query()->sole();
    expect($entry->governorate_id)->toBe($this->gaza->id)
        ->and($entry->currency)->toBe(Currency::Usd)
        ->and($entry->amount)->toBe('1500.50')
        ->and($entry->entry_date->toDateString())->toBe('2026-01-15')
        ->and($entry->created_by)->toBe($this->manager->id);

    $row = Activity::query()->where('log_name', AuditLogName::Budget->value)->sole();
    expect($row->event)->toBe('created')
        ->and($row->subject_type)->toBe(GovernorateBudgetEntry::class)
        ->and($row->subject_id)->toBe($entry->id)
        ->and($row->causer_id)->toBe($this->manager->id);
});

it('needs a note for a correction and stores it as a negative amount', function () {
    $this->actingAs($this->manager);

    $this->post(route('budgets.entries.store', $this->gaza), entryBody(['amount' => '-200.00']))->assertSessionHasErrors('note');
    $this->post(route('budgets.entries.store', $this->gaza), entryBody(['amount' => '-200.00', 'note' => '   ']))->assertSessionHasErrors('note');
    expect(GovernorateBudgetEntry::query()->count())->toBe(0);

    $this->post(route('budgets.entries.store', $this->gaza), entryBody(['amount' => '-200', 'note' => 'تخصيص مكرر']))->assertSessionHasNoErrors();

    $entry = GovernorateBudgetEntry::query()->sole();
    expect($entry->amount)->toBe('-200.00')->and($entry->note)->toBe('تخصيص مكرر');
});

it('refuses a bad entry', function (array $override, string $field) {
    $this->actingAs($this->manager)->post(route('budgets.entries.store', $this->gaza), entryBody($override))->assertSessionHasErrors($field);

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

it('has no route to change or delete a line, and a line refuses both in code', function () {
    $entry = Kit::entry($this->gaza->id, Currency::Usd, '10.00');
    $url = route('budgets.entries.store', $this->gaza);

    $this->actingAs($this->manager);
    $this->put($url, entryBody())->assertStatus(405);
    $this->patch($url, entryBody())->assertStatus(405);
    $this->delete($url)->assertStatus(405);

    $names = collect(Route::getRoutes()->getRoutes())->map(fn ($route): string => (string) $route->getName())->filter(fn (string $name): bool => str_starts_with($name, 'budgets.'));
    expect($names->contains(fn (string $name): bool => preg_match('/update|destroy|edit|delete/', $name) === 1))->toBeFalse()
        ->and(fn () => $entry->update(['amount' => '99.00']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(GovernorateBudgetEntry::query()->sole()->amount)->toBe('10.00');
});

it('answers 404 for a governorate that does not exist', function () {
    $this->actingAs($this->manager)->get(route('budgets.governorates.show', 999999))->assertNotFound();
    $this->post(route('budgets.entries.store', 999999), entryBody())->assertNotFound();

    expect(GovernorateBudgetEntry::query()->count())->toBe(0);
});

it('shows the ledger newest first, a page at a time, with the figures of the governorate', function () {
    Kit::study($this->gaza->id, Currency::Ils, '25.00');
    foreach (range(1, 27) as $day) {
        Kit::entry($this->gaza->id, Currency::Ils, '10.00', sprintf('2026-01-%02d', $day));
    }

    $this->actingAs($this->manager)->get(route('budgets.governorates.show', $this->gaza))
        ->assertInertia(fn (Assert $page) => $page
            ->component('budgets/governorate')
            ->where('governorate.name', $this->gaza->name)
            ->where('figures.0.remaining', '245.00')
            ->where('entries.meta.total', 27)
            ->where('entries.meta.last_page', 2)
            ->has('entries.data', 25)
            ->where('entries.data.0.entry_date', '27-01-2026')
            ->where('canManage', true));

    $this->get(route('budgets.governorates.show', [$this->gaza, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 2)->where('entries.data.1.entry_date', '01-01-2026'));
});

it('lets a viewer read the ledger but not add to it', function () {
    $viewer = Kit::user('budgets.view');

    $this->actingAs($viewer)->get(route('budgets.governorates.show', $this->gaza))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
    $this->post(route('budgets.entries.store', $this->gaza), entryBody())->assertForbidden();

    expect(GovernorateBudgetEntry::query()->count())->toBe(0);
});

it('answers 403 on the ledger page without budgets.view and on the write without budgets.manage', function () {
    $this->actingAs(Kit::user('budgets.manage'))->get(route('budgets.governorates.show', $this->gaza))->assertForbidden();
    $this->flushSession();
    $this->actingAs(Kit::user('reports.view'))->post(route('budgets.entries.store', $this->gaza), entryBody())->assertForbidden();
});
