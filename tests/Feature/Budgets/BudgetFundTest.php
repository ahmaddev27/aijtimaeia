<?php

use App\Enums\AuditLogName;
use App\Models\BudgetFund;
use App\Repositories\Contracts\BudgetFundRepository;
use Illuminate\Database\UniqueConstraintViolationException;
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
    Kit::seedFunds();
    $this->manager = Kit::user('budgets.view', 'budgets.manage');
});

afterEach(fn () => FakeViteManifest::remove());

it('lists the seeded funds in their order', function () {
    $this->actingAs($this->manager)->get(route('budgets.funds.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('budgets/funds')
            ->has('funds', 2)
            ->where('funds.0.name', Kit::CENTRAL)
            ->where('funds.0.is_active', true)
            ->where('funds.1.name', Kit::EMERGENCY));
});

it('adds a fund after the others and audits it', function () {
    $this->actingAs($this->manager)->post(route('budgets.funds.store'), ['name' => '  صندوق تجريبي  '])
        ->assertSessionHas('status', __('budgets.status.fund_added'));

    $fund = BudgetFund::query()->where('name', 'صندوق تجريبي')->sole();
    expect($fund->sort_order)->toBe(3)->and($fund->is_active)->toBeTrue()
        ->and(Activity::query()->where('log_name', AuditLogName::Budget->value)->where('subject_id', $fund->id)->where('event', 'created')->count())->toBe(1);
});

it('refuses a duplicate, an empty or a long name', function (string $name) {
    $this->actingAs($this->manager)->post(route('budgets.funds.store'), ['name' => $name])->assertSessionHasErrors('name');

    expect(BudgetFund::query()->count())->toBe(2);
})->with([
    'duplicate' => [Kit::CENTRAL],
    'duplicate with spaces' => ['  '.Kit::EMERGENCY.' '],
    'empty' => [''],
    'too long' => [str_repeat('م', 101)],
]);

it('switches a fund off and on, auditing only a real change', function () {
    $fund = Kit::fund(Kit::EMERGENCY);
    $this->actingAs($this->manager);

    $this->patch(route('budgets.funds.update', $fund), ['is_active' => false])->assertSessionHas('status', __('budgets.status.fund_updated'));
    expect($fund->fresh()->is_active)->toBeFalse();

    $this->patch(route('budgets.funds.update', $fund), ['is_active' => false]);
    $this->patch(route('budgets.funds.update', $fund), ['is_active' => true]);

    expect($fund->fresh()->is_active)->toBeTrue()
        ->and(Activity::query()->where('log_name', AuditLogName::Budget->value)->orderBy('id')->pluck('event')->all())->toBe(['deactivated', 'activated']);
});

it('needs a boolean to switch, and answers 404 for an unknown fund', function () {
    $this->actingAs($this->manager);

    $this->patch(route('budgets.funds.update', Kit::fund(Kit::CENTRAL)), ['is_active' => 'maybe'])->assertSessionHasErrors('is_active');
    $this->patch(route('budgets.funds.update', 999999), ['is_active' => false])->assertNotFound();
});

it('has no route that deletes a fund', function () {
    $this->actingAs($this->manager)->delete(route('budgets.funds.update', Kit::fund(Kit::CENTRAL)))->assertStatus(405);

    $deletes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'budgets.') && in_array('DELETE', $route->methods(), true));
    expect($deletes)->toHaveCount(0)->and(BudgetFund::query()->count())->toBe(2);
});

it('answers 403 without budgets.manage on every fund route', function () {
    $fund = Kit::fund(Kit::CENTRAL);
    $this->actingAs(Kit::user('budgets.view'));

    $this->get(route('budgets.funds.index'))->assertForbidden();
    $this->post(route('budgets.funds.store'), ['name' => 'صندوق آخر'])->assertForbidden();
    $this->patch(route('budgets.funds.update', $fund), ['is_active' => false])->assertForbidden();

    expect(BudgetFund::query()->count())->toBe(2)->and($fund->fresh()->is_active)->toBeTrue();
});

it('answers a name that raced past the unique rule with a validation error, not a 500', function () {
    $this->mock(BudgetFundRepository::class, function ($mock) {
        $mock->shouldReceive('nextSortOrder')->andReturn(9);
        $mock->shouldReceive('create')->andThrow(new UniqueConstraintViolationException('mysql', 'insert', [], new Exception));
    });

    $this->actingAs($this->manager)->post(route('budgets.funds.store'), ['name' => 'صندوق متسابق'])
        ->assertSessionHasErrors(['name' => __('budgets.errors.name_taken')]);
});
