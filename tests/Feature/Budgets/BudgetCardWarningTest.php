<?php

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Services\Budgets\BudgetCardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    $this->travelTo('2026-03-15 10:00:00');
    Kit::seedFunds();
    $this->alpha = Governorate::factory()->create();
    $this->alphaLine = Kit::governorateLine($this->alpha->id);
    // The humanitarian card is scoped to the governorate of the user.
    $this->approver = tap(Kit::user('disbursements.view', 'disbursements.approve'), fn ($user) => $user->update(['governorate_id' => $this->alpha->id]));
});

afterEach(fn () => FakeViteManifest::remove());

function pendingStudyOf(int $governorateId, string $amount, Currency $currency): CaseStudy
{
    return CaseStudy::factory()->create(['governorate_id' => $governorateId, 'amount' => $amount, 'currency' => $currency]);
}

it('warns on the study card when the amount is more than what is left in its currency', function () {
    Kit::monthly($this->alphaLine, Currency::Usd, '300.00', '2026-03');
    Kit::study($this->alpha->id, Currency::Usd, '100.00', '2026-03-05 09:00:00');
    $study = pendingStudyOf($this->alpha->id, '250.00', Currency::Usd);

    $this->actingAs($this->approver)->get(route('disbursements.show', $study))
        ->assertInertia(fn (Assert $page) => $page
            ->where('card.budget.warning', __('budgets.card_warning', ['amount' => BudgetCardService::isolated('250.00 دولار'), 'remaining' => BudgetCardService::isolated('200.00 دولار')]))
            ->where('card.budget.remaining.0', ['currency' => 'USD', 'label' => 'دولار', 'remaining' => '200.00'])
            ->where('card.budget.remaining.1', ['currency' => 'ILS', 'label' => 'شيكل', 'remaining' => '0.00'])
            ->where('card.actions.approve', true));
});

it('does not warn when the amount fits, and an equal amount fits', function (string $amount) {
    Kit::monthly($this->alphaLine, Currency::Usd, '300.00', '2026-03');
    $study = pendingStudyOf($this->alpha->id, $amount, Currency::Usd);

    $this->actingAs($this->approver)->get(route('disbursements.show', $study))
        ->assertInertia(fn (Assert $page) => $page->where('card.budget.warning', null));
})->with(['300.00', '299.99', '0.01']);

it('compares in the currency of the study, not across currencies', function () {
    Kit::monthly($this->alphaLine, Currency::Usd, '5000.00', '2026-03');
    $study = pendingStudyOf($this->alpha->id, '10.00', Currency::Ils);

    $this->actingAs($this->approver)->get(route('disbursements.show', $study))
        ->assertInertia(fn (Assert $page) => $page->where('card.budget.warning', fn ($warning) => str_contains((string) $warning, '10.00 شيكل')));
});

it('warns for a governorate with no budget at all, and shows what is left while the amount is not entered yet', function () {
    $withAmount = pendingStudyOf($this->alpha->id, '1.00', Currency::Usd);
    $withoutAmount = CaseStudy::factory()->create(['governorate_id' => $this->alpha->id]);

    $this->actingAs($this->approver)->get(route('disbursements.show', $withAmount))
        ->assertInertia(fn (Assert $page) => $page->where('card.budget.warning', fn ($warning) => $warning !== null));
    $this->get(route('disbursements.show', $withoutAmount))
        ->assertInertia(fn (Assert $page) => $page->where('card.budget.warning', null)->has('card.budget.remaining', 2));
});

it('never blocks the disbursement', function () {
    $study = pendingStudyOf($this->alpha->id, '250.00', Currency::Usd);

    $this->actingAs($this->approver)->post(route('disbursements.approve', $study), ['amount' => '250.00', 'currency' => 'USD'])
        ->assertSessionHasNoErrors();

    expect($study->fresh()->status->value)->toBe('disbursed');
});

it('says nothing about the budget to someone who cannot disburse, or once the study is disbursed', function () {
    Kit::monthly($this->alphaLine, Currency::Usd, '1.00', '2026-03');
    $pending = pendingStudyOf($this->alpha->id, '250.00', Currency::Usd);
    $disbursed = Kit::study($this->alpha->id, Currency::Usd, '250.00', '2026-03-05 09:00:00');

    $this->actingAs(Kit::user('disbursements.view'))->get(route('disbursements.show', $pending))
        ->assertInertia(fn (Assert $page) => $page->where('card.budget', null));
    $this->flushSession();
    $this->actingAs($this->approver)->get(route('disbursements.show', $disbursed))
        ->assertInertia(fn (Assert $page) => $page->where('card.budget', null));
});

it('warns on the humanitarian card too', function () {
    Kit::monthly($this->alphaLine, Currency::Ils, '100.00', '2026-03');
    $case = Kit::batched($this->alpha->id, Currency::Ils, '160.00');

    $this->actingAs($this->approver)->get(route('external-disbursements.show', $case))
        ->assertInertia(fn (Assert $page) => $page
            ->where('card.budget.warning', __('budgets.card_warning', ['amount' => BudgetCardService::isolated('160.00 شيكل'), 'remaining' => BudgetCardService::isolated('100.00 شيكل')]))
            ->where('card.actions.approve', true));
});

it('counts a disbursed humanitarian case against the budget of the next card', function () {
    Kit::monthly($this->alphaLine, Currency::Ils, '100.00', '2026-03');
    Kit::external($this->alpha->id, Currency::Ils, '90.00', '2026-03-05 09:00:00');
    $case = Kit::batched($this->alpha->id, Currency::Ils, '20.00');

    $this->actingAs($this->approver)->get(route('external-disbursements.show', $case))
        ->assertInertia(fn (Assert $page) => $page->where('card.budget.remaining.1.remaining', '10.00')->where('card.budget.warning', fn ($warning) => $warning !== null));
});

it('lists the active funds with what is left in each currency and warns by the own governorate only', function () {
    Kit::monthly($this->alphaLine, Currency::Usd, '100.00', '2026-03');
    Kit::monthly(Kit::fundLine(Kit::CENTRAL), Currency::Usd, '5000.00', '2026-03');
    Kit::monthly(Kit::fundLine(Kit::EMERGENCY), Currency::Ils, '70.00', '2026-03');
    Kit::study($this->alpha->id, Currency::Usd, '1000.00', '2026-03-05 09:00:00', Kit::fund(Kit::CENTRAL)->id);
    $study = pendingStudyOf($this->alpha->id, '250.00', Currency::Usd);

    $this->actingAs($this->approver)->get(route('disbursements.show', $study))
        ->assertInertia(fn (Assert $page) => $page
            ->has('card.budget.funds', 2)
            ->where('card.budget.funds.0.name', Kit::CENTRAL)
            ->where('card.budget.funds.0.remaining.0', ['currency' => 'USD', 'label' => 'دولار', 'remaining' => '4000.00'])
            ->where('card.budget.funds.1.name', Kit::EMERGENCY)
            ->where('card.budget.funds.1.remaining.1.remaining', '70.00')
            ->where('card.budget.remaining.0.remaining', '100.00')
            ->where('card.budget.warning', __('budgets.card_warning', ['amount' => BudgetCardService::isolated('250.00 دولار'), 'remaining' => BudgetCardService::isolated('100.00 دولار')])));
});

it('leaves a switched-off fund out of the card', function () {
    Kit::fund(Kit::EMERGENCY)->update(['is_active' => false]);
    $study = pendingStudyOf($this->alpha->id, '1.00', Currency::Usd);

    $this->actingAs($this->approver)->get(route('disbursements.show', $study))
        ->assertInertia(fn (Assert $page) => $page->has('card.budget.funds', 1)->where('card.budget.funds.0.name', Kit::CENTRAL));
});

it('still offers the active funds for a letter with no governorate, and never warns', function () {
    $card = app(BudgetCardService::class)->forCard(null, '999.00', Currency::Ils);

    expect($card['remaining'])->toBe([])
        ->and($card['warning'])->toBeNull()
        ->and($card['funds'])->toHaveCount(2)
        ->and($card['funds'][0]['name'])->toBe(Kit::CENTRAL);
});
