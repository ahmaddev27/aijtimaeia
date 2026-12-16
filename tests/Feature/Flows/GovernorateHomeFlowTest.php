<?php

use App\Enums\Currency;
use App\Models\MemberRequest;
use App\Models\User;
use App\Services\Budgets\BudgetMonth;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\BudgetTestKit as Budget;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

/**
 * The numbers the home page shows right now, read through its route.
 *
 * @return array<string, mixed>
 */
function flowHome(): array
{
    $props = [];
    test()->get(route('governorate.home'))->assertOk()->assertInertia(function (Assert $page) use (&$props): void {
        $props = $page->toArray()['props'];
    });

    return $props;
}

it('walks a governorate from its first sign-in page through a letter and a disbursement to the numbers of the month', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Budget::seedFunds();
    $account = User::factory()->governorateAccount()->create()->assignRole('governorate_staff');
    $rival = User::factory()->governorateAccount()->create()->assignRole('governorate_staff');
    $month = BudgetMonth::current();
    Budget::monthly(Budget::governorateLine((int) $account->governorate_id), Currency::Ils, '1000.00', sprintf('%04d-%02d', $month->year, $month->month));
    $request = MemberRequest::factory()->create(['governorate_id' => $account->governorate_id]);

    // The root address opens the home page, which starts with one waiting request and the whole budget.
    $this->actingAs($account);
    $this->get(route('home'))->assertRedirect(route('governorate.home'));
    $home = flowHome();
    expect($home['requests']['link'])->toEqual(['total' => 1, 'pending' => 1, 'approved' => 0, 'rejected' => 0])
        ->and($home['letters'])->toEqual(['letters' => 0, 'requests' => 0])
        ->and($home['committee']['pending'])->toBe(0)
        ->and(collect($home['budget'])->firstWhere('currency', 'ILS')['remaining'])->toBe('1000.00');

    // The decision moves the request between the numbers.
    $this->post(route('governorate.member-requests.approve', $request))->assertSessionHasNoErrors();
    expect(flowHome()['requests']['link'])->toEqual(['total' => 1, 'pending' => 0, 'approved' => 1, 'rejected' => 0]);

    // The letter shows as a letter and as a study waiting at the committee.
    $this->post(route('governorate.letters.store'), Kit::letterInput([$request->id]))->assertSessionHasNoErrors();
    $home = flowHome();
    expect($home['letters'])->toEqual(['letters' => 1, 'requests' => 1])->and($home['committee']['pending'])->toBe(1);

    // The committee disburses it: the study leaves «قيد الانتظار», the amount shows in its currency, and the budget is spent.
    $this->flushSession();
    $this->actingAs(AuthorizationHelpers::superAdmin());
    $this->post(route('disbursements.approve', $request->fresh()->case_study_id), ['amount' => '250.00', 'currency' => 'ILS'])->assertSessionHasNoErrors();

    $this->flushSession();
    $this->actingAs($account);
    $home = flowHome();
    $paid = collect($home['committee']['disbursed_amounts'])->keyBy('currency');
    $budget = collect($home['budget'])->firstWhere('currency', 'ILS');
    expect($home['committee'])->toMatchArray(['pending' => 0, 'disbursed' => 1, 'rejected' => 0])
        ->and($paid['ILS']['amount'])->toBe('250.00')->and($paid['USD']['amount'])->toBe('0.00')
        ->and($budget)->toMatchArray(['spent' => '250.00', 'remaining' => '750.00']);

    // Another month has none of it, and another governorate's account sees none of it in any month.
    $this->get(route('governorate.home', ['year' => $month->year - 1, 'month' => 1]))->assertInertia(fn (Assert $page) => $page
        ->where('requests.link.total', 0)->where('letters.letters', 0)->where('committee.disbursed', 0));
    $this->flushSession();
    $this->actingAs($rival);
    $home = flowHome();
    expect($home['requests']['link']['total'])->toBe(0)->and($home['letters']['letters'])->toBe(0)->and($home['committee']['disbursed'])->toBe(0)
        ->and(collect($home['budget'])->firstWhere('currency', 'ILS')['spent'])->toBe('0.00');
});
