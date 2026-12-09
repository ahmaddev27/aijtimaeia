<?php

use App\Enums\Currency;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\User;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use Carbon\CarbonImmutable;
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
    // Outside the month: the last minute of February in business time, and a request of another governorate in March.
    homeRequest($this->gov, '2026-02-28 21:30:00');
    homeRequest($this->other, $inMarch);

    expect(homeProps($this->account)['requests'])->toEqual([
        'link' => ['total' => 4, 'pending' => 2, 'approved' => 1, 'rejected' => 1],
        'manual' => 2,
        'import' => 1,
    ]);
});

it('starts the month at midnight of business time, not of UTC', function () {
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

it('shows exactly the line of the budget report for the same governorate, month and currency, with other lines around it', function () {
    $mine = Budget::governorateLine($this->gov);
    $otherLine = Budget::governorateLine($this->other);
    $fund = Budget::fund(Budget::CENTRAL);
    foreach ([Currency::Ils, Currency::Usd] as $currency) {
        $unit = $currency === Currency::Ils ? 1 : 3;
        Budget::monthly($mine, $currency, (string) (800 * $unit).'.00', '2026-02');
        Budget::monthly($mine, $currency, (string) (1000 * $unit).'.00', '2026-03');
        Budget::extra($mine, $currency, (string) (25 * $unit).'.50', '2026-03');
        Budget::study($this->gov, $currency, (string) (300 * $unit).'.00', '2026-02-10 09:00:00');
        Budget::study($this->gov, $currency, (string) (120 * $unit).'.00', '2026-03-10 09:00:00');
        Budget::external($this->gov, $currency, (string) (15 * $unit).'.25', '2026-03-11 09:00:00');
        // Not this line: another governorate's ledger and spending, and spending charged to a fund of the same governorate.
        Budget::monthly($otherLine, $currency, '7777.00', '2026-03');
        Budget::study($this->other, $currency, '555.00', '2026-03-10 09:00:00');
        Budget::study($this->gov, $currency, '999.00', '2026-03-12 09:00:00', $fund->id);
        Budget::monthly(Budget::fundLine(Budget::CENTRAL), $currency, '4444.00', '2026-03');
    }
    $homeBudget = collect(homeProps($this->account)['budget'])->keyBy('currency');

    foreach ([Currency::Ils, Currency::Usd] as $currency) {
        $report = app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth(2026, 3), $currency));
        $row = collect($report['rows'])->firstWhere('key', 'g'.$this->gov);

        expect($homeBudget[$currency->value])->toMatchArray([
            'monthly' => $row['monthly'], 'carried' => $row['carried'], 'extra' => $row['extra'], 'spent' => $row['spent'], 'remaining' => $row['remaining'],
        ])->and($row['spent'])->not->toBe('0.00');
    }
});

it('reads only the groups of the line from the budget repository when it is given one', function () {
    $mine = Budget::governorateLine($this->gov);
    Budget::monthly($mine, Currency::Ils, '10.00', '2026-03');
    Budget::monthly(Budget::governorateLine($this->other), Currency::Ils, '20.00', '2026-03');
    Budget::study($this->gov, Currency::Ils, '5.00', '2026-03-10 09:00:00');
    Budget::study($this->other, Currency::Ils, '6.00', '2026-03-10 09:00:00');
    Budget::external($this->other, Currency::Ils, '7.00', '2026-03-10 09:00:00');
    $period = new BudgetPeriod(new BudgetMonth(2026, 3), Currency::Ils);
    $repository = app(GovernorateBudgetRepository::class);

    expect($repository->entrySums($period))->toHaveCount(2)
        ->and($repository->entrySums($period, $mine))->toHaveCount(1)
        ->and($repository->studySpend($period))->toHaveCount(2)
        ->and($repository->studySpend($period, $mine))->toHaveCount(1)
        ->and($repository->externalSpend($period))->toHaveCount(1)
        ->and($repository->externalSpend($period, $mine))->toBe([]);
});

it('ends the month at the business-time midnight, and a UTC evening that is already the next day belongs to the next month', function () {
    $zone = config('app.business_timezone');
    $endOfMarch = CarbonImmutable::parse('2026-04-01 00:00:00', $zone)->utc();
    $startOfMarch = CarbonImmutable::parse('2026-03-01 00:00:00', $zone)->utc();
    homeRequest($this->gov, $startOfMarch->subMinute()->format('Y-m-d H:i:s'));
    homeRequest($this->gov, $startOfMarch->format('Y-m-d H:i:s'));
    homeRequest($this->gov, $endOfMarch->subMinute()->format('Y-m-d H:i:s'));
    homeRequest($this->gov, $endOfMarch->format('Y-m-d H:i:s'));
    // Late in UTC on the 31st, but already April in business time.
    $utcEvening = CarbonImmutable::parse('2026-03-31 23:30:00', 'UTC');
    expect($utcEvening->setTimezone($zone)->month)->toBe(4);
    homeRequest($this->gov, $utcEvening->format('Y-m-d H:i:s'));
    GovernorateLetter::factory()->create(['governorate_id' => $this->gov, 'requests_count' => 1, 'created_at' => $endOfMarch->subMinute()->format('Y-m-d H:i:s')]);
    GovernorateLetter::factory()->create(['governorate_id' => $this->gov, 'requests_count' => 1, 'created_at' => $endOfMarch->format('Y-m-d H:i:s')]);

    $march = homeProps($this->account, ['year' => 2026, 'month' => 3]);
    $april = homeProps($this->account, ['year' => 2026, 'month' => 4]);

    expect($march['requests']['link']['total'])->toBe(2)->and($march['letters']['letters'])->toBe(1)
        ->and($april['requests']['link']['total'])->toBe(2)->and($april['letters']['letters'])->toBe(1);
});

it('counts a study in the month its letter was sent, even when it is disbursed in the next month, while the budget spends it when disbursed', function () {
    CaseStudy::factory()->disbursed()->create([
        'sender_governorate_id' => $this->gov, 'governorate_id' => $this->gov, 'currency' => Currency::Ils, 'amount' => '80.00',
        'created_at' => '2026-03-06 09:00:00', 'disbursed_at' => '2026-04-08 09:00:00',
    ]);

    $march = homeProps($this->account, ['year' => 2026, 'month' => 3]);
    $april = homeProps($this->account, ['year' => 2026, 'month' => 4]);
    $spent = fn (array $props): string => collect($props['budget'])->firstWhere('currency', 'ILS')['spent'];

    expect($march['committee']['disbursed'])->toBe(1)->and($march['committee']['disbursed_amounts'][1]['amount'])->toBe('80.00')
        ->and($spent($march))->toBe('0.00')
        ->and($april['committee']['disbursed'])->toBe(0)->and($april['committee']['disbursed_amounts'][1]['amount'])->toBe('0.00')
        ->and($spent($april))->toBe('80.00');
});

it('says in its own words that the committee numbers follow the sending month', function () {
    expect(homeProps($this->account)['notes']['committee'])->toBe(__('governorate_portal.home.committee_note'))->not->toBe('');
});
