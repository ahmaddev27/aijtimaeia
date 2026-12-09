<?php

use App\Enums\Currency;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
    Budget::seedFunds();
    $this->travelTo('2026-03-15 10:00:00');
    $this->account = Kit::account();
    $this->gov = $this->account->governorate_id;
    $this->other = Governorate::factory()->create()->id;
});
afterEach(fn () => FakeViteManifest::remove());

/**
 * The props of the home page as the account sees them.
 *
 * @param  array<string, mixed>  $query
 * @return array<string, mixed>
 */
function homeProps(User $user, array $query = []): array
{
    $props = [];
    test()->actingAs($user)->get(route('governorate.home', $query))->assertOk()
        ->assertInertia(function (Assert $page) use (&$props): void {
            $page->component('governorate/home');
            $props = $page->toArray()['props'];
        });

    return $props;
}

/** @param  array<string, mixed>  $attributes */
function homeRequest(int $governorateId, string $createdAt, MemberRequestStatus $status = MemberRequestStatus::Pending, array $attributes = []): MemberRequest
{
    return MemberRequest::factory()->create(['governorate_id' => $governorateId, 'status' => $status, 'created_at' => $createdAt, ...$attributes]);
}

it('counts the link requests of the month by status and the cases added by hand or import apart', function () {
    $inMarch = '2026-03-10 09:00:00';
    homeRequest($this->gov, $inMarch);
    homeRequest($this->gov, $inMarch);
    homeRequest($this->gov, $inMarch, MemberRequestStatus::Approved);
    homeRequest($this->gov, $inMarch, MemberRequestStatus::Rejected);
    MemberRequest::factory()->added()->count(2)->create(['governorate_id' => $this->gov, 'created_at' => $inMarch]);
    MemberRequest::factory()->added(MemberRequestSource::Import)->create(['governorate_id' => $this->gov, 'created_at' => $inMarch]);
    // Outside the month: the last minute of February in Gaza, and a request of another governorate in March.
    homeRequest($this->gov, '2026-02-28 21:30:00');
    homeRequest($this->other, $inMarch);

    expect(homeProps($this->account)['requests'])->toEqual([
        'link' => ['total' => 4, 'pending' => 2, 'approved' => 1, 'rejected' => 1],
        'manual' => 2,
        'import' => 1,
    ]);
});

it('starts the month at midnight of Gaza, not of UTC', function () {
    homeRequest($this->gov, '2026-02-28 22:30:00');

    expect(homeProps($this->account)['requests']['link']['total'])->toBe(1);
});

it('counts the letters of the month and the requests they carry', function () {
    GovernorateLetter::factory()->create(['governorate_id' => $this->gov, 'requests_count' => 3, 'created_at' => '2026-03-05 09:00:00']);
    GovernorateLetter::factory()->create(['governorate_id' => $this->gov, 'requests_count' => 2, 'created_at' => '2026-03-20 09:00:00']);
    GovernorateLetter::factory()->create(['governorate_id' => $this->gov, 'requests_count' => 7, 'created_at' => '2026-02-10 09:00:00']);
    GovernorateLetter::factory()->create(['governorate_id' => $this->other, 'requests_count' => 9, 'created_at' => '2026-03-05 09:00:00']);

    expect(homeProps($this->account)['letters'])->toEqual(['letters' => 2, 'requests' => 5]);
});

it('counts what the committee did with the studies of its letters, and the paid amount per currency', function () {
    $inMarch = ['sender_governorate_id' => $this->gov, 'created_at' => '2026-03-06 09:00:00'];
    CaseStudy::factory()->count(2)->create($inMarch);
    CaseStudy::factory()->disbursed()->create([...$inMarch, 'amount' => '100.50', 'currency' => Currency::Ils]);
    CaseStudy::factory()->disbursed()->create([...$inMarch, 'amount' => '49.50', 'currency' => Currency::Ils]);
    CaseStudy::factory()->disbursed()->create([...$inMarch, 'amount' => '30.00', 'currency' => Currency::Usd]);
    CaseStudy::factory()->rejected()->create($inMarch);
    // Out: another month, another governorate, a study no letter of a governorate made, and a deleted one.
    CaseStudy::factory()->create([...$inMarch, 'created_at' => '2026-02-06 09:00:00']);
    CaseStudy::factory()->disbursed()->create(['sender_governorate_id' => $this->other, 'created_at' => '2026-03-06 09:00:00']);
    CaseStudy::factory()->disbursed()->create(['created_at' => '2026-03-06 09:00:00']);
    CaseStudy::factory()->create($inMarch)->delete();

    $committee = homeProps($this->account)['committee'];

    expect($committee['pending'])->toBe(2)->and($committee['disbursed'])->toBe(3)->and($committee['rejected'])->toBe(1)
        ->and($committee['disbursed_amounts'])->toEqual([
            ['currency' => 'USD', 'label' => 'دولار', 'amount' => '30.00'],
            ['currency' => 'ILS', 'label' => 'شيكل', 'amount' => '150.00'],
        ]);
});

it('shows the budget line of the governorate per currency from the same figures as the budget report', function () {
    $line = Budget::governorateLine($this->gov);
    Budget::monthly($line, Currency::Ils, '500.00', '2026-02');
    Budget::study($this->gov, Currency::Ils, '200.00', '2026-02-10 09:00:00');
    Budget::monthly($line, Currency::Ils, '1000.00', '2026-03');
    Budget::extra($line, Currency::Ils, '50.00', '2026-03');
    Budget::study($this->gov, Currency::Ils, '400.00', '2026-03-10 09:00:00');
    Budget::monthly($line, Currency::Usd, '100.00', '2026-03');
    Budget::study($this->gov, Currency::Usd, '260.00', '2026-03-12 09:00:00');
    Budget::monthly(Budget::governorateLine($this->other), Currency::Ils, '9999.00', '2026-03');

    $budget = collect(homeProps($this->account)['budget'])->keyBy('currency');

    expect($budget->keys()->all())->toBe(['USD', 'ILS'])
        ->and($budget['ILS'])->toMatchArray(['monthly' => '1000.00', 'carried' => '300.00', 'extra' => '50.00', 'spent' => '400.00', 'remaining' => '950.00'])
        ->and($budget['USD'])->toMatchArray(['monthly' => '100.00', 'carried' => '0.00', 'extra' => '0.00', 'spent' => '260.00', 'remaining' => '-160.00']);
});

it('shows zeros for a governorate with no data', function () {
    $props = homeProps($this->account);

    expect($props['requests'])->toEqual(['link' => ['total' => 0, 'pending' => 0, 'approved' => 0, 'rejected' => 0], 'manual' => 0, 'import' => 0])
        ->and($props['letters'])->toEqual(['letters' => 0, 'requests' => 0])
        ->and($props['committee']['disbursed_amounts'][1]['amount'])->toBe('0.00')
        ->and($props['budget'][0]['remaining'])->toBe('0.00');
});

it('opens on the current month and follows the month and year it is given', function () {
    homeRequest($this->gov, '2026-01-10 09:00:00');

    $current = homeProps($this->account);
    $january = homeProps($this->account, ['year' => 2026, 'month' => 1]);

    expect($current['period'])->toMatchArray(['year' => 2026, 'month' => 3, 'name' => 'مارس', 'from' => '2026-03-01', 'to' => '2026-03-31'])
        ->and($current['requests']['link']['total'])->toBe(0)
        ->and($january['period'])->toMatchArray(['year' => 2026, 'month' => 1, 'name' => 'يناير', 'from' => '2026-01-01', 'to' => '2026-01-31'])
        ->and($january['requests']['link']['total'])->toBe(1)
        ->and(array_column($current['options']['months'], 'label'))->toBe(['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر']);
});

it('refuses a month or a year that is not one', function (array $query, string $field) {
    $this->actingAs($this->account)->get(route('governorate.home', $query))->assertSessionHasErrors($field);
})->with([
    'month 13' => [['month' => 13], 'month'],
    'month text' => [['month' => 'x'], 'month'],
    'year 1999' => [['year' => 1999], 'year'],
]);

it('takes the governorate from the account and ignores one in the request', function () {
    homeRequest($this->other, '2026-03-10 09:00:00');

    $props = homeProps($this->account, ['governorate_id' => $this->other, 'governorate' => $this->other]);

    expect($props['requests']['link']['total'])->toBe(0);
});

it('never shows one governorate the numbers of another', function () {
    $second = Kit::account();
    homeRequest($this->gov, '2026-03-10 09:00:00');
    GovernorateLetter::factory()->create(['governorate_id' => $this->gov, 'requests_count' => 4, 'created_at' => '2026-03-05 09:00:00']);
    CaseStudy::factory()->disbursed()->create(['sender_governorate_id' => $this->gov, 'created_at' => '2026-03-06 09:00:00']);
    Budget::monthly(Budget::governorateLine($this->gov), Currency::Ils, '700.00', '2026-03');

    $mine = homeProps($this->account);
    $theirs = homeProps($second);

    expect($mine['requests']['link']['total'])->toBe(1)->and($mine['letters']['letters'])->toBe(1)->and($mine['committee']['disbursed'])->toBe(1)
        ->and(collect($mine['budget'])->firstWhere('currency', 'ILS')['monthly'])->toBe('700.00')
        ->and($theirs['requests']['link']['total'])->toBe(0)->and($theirs['letters']['letters'])->toBe(0)->and($theirs['committee']['disbursed'])->toBe(0)
        ->and(collect($theirs['budget'])->firstWhere('currency', 'ILS')['monthly'])->toBe('0.00');
});

it('carries numbers only: no name, id number or phone of a request', function () {
    $request = homeRequest($this->gov, '2026-03-10 09:00:00', MemberRequestStatus::Pending, ['full_name' => 'اسم فريد للفحص']);
    $nationalId = DB::table('persons')->where('id', $request->person_id)->value('national_id');
    $json = json_encode(homeProps($this->account), JSON_UNESCAPED_UNICODE);

    expect($json)->not->toContain('اسم فريد للفحص')->and($json)->not->toContain((string) $nationalId);
});

it('offers a link only to the lists the account may open', function () {
    expect(homeProps($this->account)['links'])->toBe(['requests' => true, 'letters' => true]);

    $this->account->syncRoles([])->givePermissionTo('member_requests.view');

    expect(homeProps($this->account->fresh())['links'])->toBe(['requests' => true, 'letters' => false]);

    $this->account->revokePermissionTo('member_requests.view');

    expect(homeProps($this->account->fresh())['links'])->toBe(['requests' => false, 'letters' => false]);
});

it('answers staff and the super admin with 403 and a guest with the login page', function () {
    $this->actingAs(Kit::manager())->get(route('governorate.home'))->assertForbidden();

    $this->flushSession();
    $this->actingAs(AuthorizationHelpers::superAdmin())->get(route('governorate.home'))->assertForbidden();

    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->get(route('governorate.home'))->assertRedirect(route('login'));
});

it('sends a governorate account to the home page from the root address', function () {
    $this->actingAs($this->account)->get(route('home'))->assertRedirect(route('governorate.home'));
});

it('asks the database a fixed number of questions however many rows there are', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        homeProps($this->account);

        return count(DB::getQueryLog());
    };

    $count();
    $few = $count();
    MemberRequest::factory()->count(5)->create(['governorate_id' => $this->gov, 'created_at' => '2026-03-10 09:00:00']);
    CaseStudy::factory()->disbursed()->count(5)->create(['sender_governorate_id' => $this->gov, 'created_at' => '2026-03-06 09:00:00']);

    expect($count())->toBe($few);
});
