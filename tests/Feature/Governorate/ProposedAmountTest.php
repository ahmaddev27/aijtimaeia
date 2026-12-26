<?php

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\MemberRequestStatus;
use App\Models\CaseStudy;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Services\CaseStudies\RepeatedStudy;
use App\Services\Governorate\GovernorateLetterService;
use App\Services\Pdf\GovernorateLetterDocument;
use App\Services\Pdf\GovernorateLetterRenderer;
use App\Services\Reports\CaseStudyReportFilters;
use App\Services\Reports\DisbursementReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;
use Tests\Support\GovernorateTestKit as Kit;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

function proposalRequest(int $governorateId, array $attributes = []): MemberRequest
{
    return MemberRequest::factory()->create(['governorate_id' => $governorateId, 'status' => MemberRequestStatus::Approved, ...$attributes]);
}

/**
 * A letter of three requests with a different proposal each: 100 ILS, 200.50 ILS and 40 USD.
 *
 * @return array{0: GovernorateLetter, 1: list<CaseStudy>}
 */
function sentProposals(object $account): array
{
    $ids = array_map(fn (): int => proposalRequest($account->governorate_id)->id, range(1, 3));
    $letter = app(GovernorateLetterService::class)->send($account, $ids, null, [
        ['amount' => '100.00', 'currency' => 'ILS'],
        ['amount' => '200.50', 'currency' => 'ILS'],
        ['amount' => '40.00', 'currency' => 'USD'],
    ]);

    return [$letter, CaseStudy::query()->orderBy('outgoing_number')->get()->all()];
}

it('keeps the proposed amount on the study and frozen in the letter', function () {
    $account = Kit::account();
    [$letter, $studies] = sentProposals($account);

    expect($studies[0]->proposed_amount)->toBe('100.00')->and($studies[0]->proposed_currency)->toBe(Currency::Ils)
        ->and($studies[1]->proposed_amount)->toBe('200.50')
        ->and($studies[2]->proposed_currency)->toBe(Currency::Usd)
        ->and($studies[0]->amount)->toBeNull()->and($studies[0]->currency)->toBeNull()
        ->and($letter->snapshot[1])->toMatchArray(['proposed_amount' => '200.50', 'proposed_currency' => 'ILS']);
});

it('writes the proposed amounts into the audit of the letter and of each study, with nothing personal', function () {
    $account = Kit::account();
    $letterEntries = fn () => Activity::query()->where('subject_type', GovernorateLetter::class)->where('event', 'created')->get();
    sentProposals($account);

    $letter = json_encode($letterEntries()->map->attribute_changes->all());
    $studies = json_encode(Activity::query()->where('subject_type', CaseStudy::class)->where('event', 'created')->get()->map->attribute_changes->all());

    expect($letter)->toContain('"ILS":"300.50"')->toContain('"USD":"40.00"')
        ->and($studies)->toContain('"proposed_amount":"200.50"')->toContain('"proposed_currency":"USD"')
        ->and($letter.$studies)->not->toContain('"name"')->not->toContain('national_id');
});

it('refuses a letter with no proposed amount or currency for a request, naming the request, and saves nothing', function (array $broken, string $field) {
    $account = Kit::account();
    $ids = array_map(fn (): int => proposalRequest($account->governorate_id)->id, range(1, 3));
    $input = Kit::letterInput($ids);
    $input['proposals'][1] = $broken;

    $this->actingAs($account)->post(route('governorate.letters.store'), $input)
        ->assertSessionHasErrors("proposals.1.{$field}");

    expect(session('errors')->get("proposals.1.{$field}")[0])->toContain('2')
        ->and(GovernorateLetter::query()->count())->toBe(0)
        ->and(CaseStudy::query()->count())->toBe(0)
        ->and(MemberRequest::query()->whereNotNull('letter_id')->count())->toBe(0);
})->with([
    'no amount' => [['currency' => 'ILS'], 'amount'],
    'empty amount' => [['amount' => '', 'currency' => 'ILS'], 'amount'],
    'zero' => [['amount' => '0', 'currency' => 'ILS'], 'amount'],
    'negative' => [['amount' => '-5', 'currency' => 'ILS'], 'amount'],
    'letters' => [['amount' => 'abc', 'currency' => 'ILS'], 'amount'],
    'three decimals' => [['amount' => '10.123', 'currency' => 'ILS'], 'amount'],
    'above the limit' => [['amount' => '10000000000', 'currency' => 'ILS'], 'amount'],
    'no currency' => [['amount' => '10'], 'currency'],
    'unknown currency' => [['amount' => '10', 'currency' => 'EUR'], 'currency'],
]);

it('refuses a letter that has fewer proposals than requests', function () {
    $account = Kit::account();
    $ids = array_map(fn (): int => proposalRequest($account->governorate_id)->id, range(1, 2));
    $input = Kit::letterInput($ids);
    unset($input['proposals'][1]);

    $this->actingAs($account)->post(route('governorate.letters.store'), $input)->assertSessionHasErrors('proposals.1.amount');

    expect(GovernorateLetter::query()->count())->toBe(0);
});

it('accepts Arabic-Indic digits like the disbursement amount does', function () {
    $account = Kit::account();
    $request = proposalRequest($account->governorate_id);
    $input = Kit::letterInput([$request->id]);
    $input['proposals'][0]['amount'] = '١٢٠٫٥';

    $this->actingAs($account)->post(route('governorate.letters.store'), $input)->assertSessionHasNoErrors();

    expect(CaseStudy::query()->sole()->proposed_amount)->toBe('120.50');
});

it('refuses a missing proposal in the service too, so no caller can skip the rule', function () {
    $account = Kit::account();
    $request = proposalRequest($account->governorate_id);

    expect(fn () => app(GovernorateLetterService::class)->send($account, [$request->id], null, []))->toThrow(ValidationException::class);

    expect(GovernorateLetter::query()->count())->toBe(0)->and($request->fresh()->letter_id)->toBeNull();
});

it('gives the new-letter page the currencies to choose from', function () {
    $account = Kit::account();

    $this->actingAs($account)->get(route('governorate.letters.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('currencies', [['value' => 'USD', 'label' => 'دولار'], ['value' => 'ILS', 'label' => 'شيكل']]));
});

it('shows the governorate the amount and the totals per currency of a sent letter', function () {
    $account = Kit::account();
    [$letter] = sentProposals($account);

    $this->actingAs($account)->get(route('governorate.letters.show', $letter->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('letter.names.1.proposed', ['amount' => '200.50', 'currency_label' => 'شيكل'])
            ->where('letter.proposed_totals', ['40 دولار', '300.50 شيكل']));
});

it('shows an old letter without proposals as it always was', function () {
    $account = Kit::account();
    $old = GovernorateLetter::factory()->create(['governorate_id' => $account->governorate_id, 'snapshot' => [['request_id' => 1, 'name' => 'اسم', 'national_id' => '1', 'phone' => '2', 'region' => 'م', 'summary' => 'ملخص']]]);

    $this->actingAs($account)->get(route('governorate.letters.show', $old->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('letter.names.0.proposed', null)->where('letter.names.0.result', null)->where('letter.proposed_totals', []));
});

it('prints the column and the totals only on a letter that holds proposals', function () {
    $row = ['serial' => 1, 'name' => 'اسم', 'nationalId' => '1', 'phone' => '2', 'region' => 'م', 'summary' => 'ملخص'];
    $make = fn (array $rows, array $totals) => app(GovernorateLetterRenderer::class)->html(new GovernorateLetterDocument(
        letterNumber: '1/2026', letterDate: CarbonImmutable::parse('2026-03-01'), governorate: 'محافظة تجريبية', accountName: 'حساب', note: null, rows: $rows, proposedTotals: $totals,
    ));

    $old = $make([$row], []);
    $new = $make([[...$row, 'proposed' => '150 شيكل']], ['150 شيكل']);

    expect($old)->not->toContain('المبلغ المقترح')
        ->and($new)->toContain('المبلغ المقترح')->toContain('150 شيكل')->toContain('مجموع المبلغ المقترح');
});

it('streams the pdf of a letter with proposals', function () {
    $account = Kit::account();
    [$letter] = sentProposals($account);

    $response = $this->actingAs($account)->get(route('governorate.letters.pdf', $letter->id))->assertOk();

    expect(substr($response->streamedContent(), 0, 5))->toBe('%PDF-');
});

it('tells the governorate where each request stands, from the study, never stored', function () {
    $account = Kit::account();
    [$letter, $studies] = sentProposals($account);
    $studies[1]->update(['status' => CaseStudyStatus::Disbursed, 'amount' => '200.50', 'currency' => Currency::Ils, 'disbursed_at' => now()]);
    $studies[2]->update(['status' => CaseStudyStatus::Rejected, 'rejected_at' => now(), 'rejection_reason' => 'سبب داخلي للجنة']);
    $props = null;

    $this->actingAs($account)->get(route('governorate.letters.show', $letter->id))
        ->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });
    $results = array_column($props['letter']['names'], 'result');

    expect($results[0])->toBe(['status' => 'pending', 'label' => 'بانتظار اللجنة'])
        ->and($results[1])->toBe(['status' => 'approved', 'label' => 'اعتُمد كما هو'])
        ->and($results[2])->toBe(['status' => 'rejected', 'label' => 'لم يُعتمد'])
        ->and(json_encode($props, JSON_UNESCAPED_UNICODE))->not->toContain('سبب داخلي للجنة');

    $studies[0]->update(['status' => CaseStudyStatus::Disbursed, 'amount' => '120.00', 'currency' => Currency::Usd, 'disbursed_at' => now()]);
    $this->get(route('governorate.letters.show', $letter->id))
        ->assertInertia(fn (Assert $page) => $page->where('letter.names.0.result', ['status' => 'changed', 'label' => 'عُدّل إلى 120 دولار']));

    $studies[0]->update(['status' => CaseStudyStatus::Pending, 'amount' => null, 'currency' => null]);
    $this->get(route('governorate.letters.show', $letter->id))
        ->assertInertia(fn (Assert $page) => $page->where('letter.names.0.result.status', 'pending'));
});

it('reads the results of a letter with the same number of queries whatever its length', function () {
    $account = Kit::account();
    $count = function (int $requests) use ($account): int {
        $ids = array_map(fn (): int => proposalRequest($account->governorate_id)->id, range(1, $requests));
        $letter = app(GovernorateLetterService::class)->send($account, $ids, null, Kit::proposals($requests));
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($account)->get(route('governorate.letters.show', $letter->id))->assertOk();

        return count(DB::getQueryLog());
    };
    $count(1);

    expect($count(5))->toBe($count(1));
});

it('keeps another governorate out of the results', function () {
    $mine = Kit::account();
    $other = Kit::account();
    [$letter] = sentProposals($mine);

    $this->actingAs($other)->get(route('governorate.letters.show', $letter->id))->assertNotFound();
});

it('shows the committee the proposed amount and the study of each request, to a viewer who may open studies', function () {
    $account = Kit::account();
    [$letter, $studies] = sentProposals($account);

    $this->actingAs(AuthorizationHelpers::superAdmin())->get(route('incoming-letters.show', $letter->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('letter.names.2.proposed', ['amount' => '40.00', 'currency_label' => 'دولار'])
            ->where('letter.names.0.study_id', $studies[0]->id)
            ->where('letter.proposed_totals', ['40 دولار', '300.50 شيكل']));
});

it('does not tell a viewer without case_studies.view which study a request made', function () {
    $account = Kit::account();
    [$letter] = sentProposals($account);
    $viewer = Kit::manager(['governorate_letters.view']);

    $this->actingAs($viewer)->get(route('incoming-letters.show', $letter->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('letter.names.0.proposed.amount', '100.00')->missing('letter.names.0.study_id'));
});

it('lists the proposed amount in the pending queue', function () {
    $account = Kit::account();
    sentProposals($account);

    $this->actingAs(AuthorizationHelpers::superAdmin())->get(route('disbursements.pending'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('cases.data.0.proposed', '100 شيكل')->where('cases.data.2.proposed', '40 دولار'));
});

it('shows the proposal on the study page and on the approval card', function () {
    $account = Kit::account();
    [, $studies] = sentProposals($account);
    $admin = AuthorizationHelpers::superAdmin();

    $this->actingAs($admin)->get(route('case-studies.show', $studies[1]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('study.proposed', ['amount' => '200.50', 'currency' => 'ILS', 'currency_label' => 'شيكل']));
    $this->get(route('disbursements.show', $studies[1]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('card.proposed.amount', '200.50')->where('card.amount', null));
});

it('lets the committee approve as proposed, change the amount or reject, with the existing routes', function () {
    $account = Kit::account();
    [$letter, $studies] = sentProposals($account);
    $this->actingAs(AuthorizationHelpers::superAdmin());

    $this->post(route('disbursements.approve', $studies[0]), ['amount' => '100.00', 'currency' => 'ILS'])->assertSessionHasNoErrors();
    $this->post(route('disbursements.approve', $studies[1]), ['amount' => '150', 'currency' => 'ILS'])->assertSessionHasNoErrors();
    $this->post(route('disbursements.reject', $studies[2]), ['reason' => 'سبب الرفض'])->assertSessionHasNoErrors();

    // The proposal stays beside what was approved.
    expect($studies[1]->fresh()->proposed_amount)->toBe('200.50')->and($studies[1]->fresh()->amount)->toBe('150.00');

    $this->flushSession();
    $this->actingAs($account)->get(route('governorate.letters.show', $letter->id))
        ->assertInertia(fn (Assert $page) => $page
            ->where('letter.names.0.result.label', 'اعتُمد كما هو')
            ->where('letter.names.1.result.label', 'عُدّل إلى 150 شيكل')
            ->where('letter.names.2.result.label', 'لم يُعتمد'));
});

it('does not copy the proposal into a repeated disbursement', function () {
    $source = CaseStudy::factory()->disbursed()->proposing('150.00')->create();
    $fields = app(RepeatedStudy::class);

    expect($fields->study($source))->not->toHaveKey('proposed_amount')->not->toHaveKey('proposed_currency')
        ->and($fields->sender($source))->not->toHaveKey('proposed_amount');
});

it('leaves the proposal alone when a pending study is edited', function () {
    $study = CaseStudy::factory()->proposing('150.00', Currency::Usd)->create();
    $writer = AuthorizationHelpers::superAdmin();

    $this->actingAs($writer)->put(route('case-studies.update', $study), [
        'family_size' => '7', 'housing_type' => 'owned', 'case_description' => 'وصف الحالة',
        'sender_type' => 'other', 'sender_name' => 'جهة تجريبية', 'proposed_amount' => '999', 'proposed_currency' => 'ILS',
    ])->assertSessionHasNoErrors();

    expect($study->fresh()->family_size)->toBe(7)
        ->and($study->fresh()->proposed_amount)->toBe('150.00')->and($study->fresh()->proposed_currency)->toBe(Currency::Usd);
});

it('never counts a proposal in the disbursement report', function () {
    CaseStudy::factory()->proposing('500.00')->create();
    CaseStudy::factory()->disbursed()->proposing('900.00')->create(['amount' => '100.00', 'currency' => Currency::Ils, 'disbursed_at' => '2026-02-10 09:00:00']);

    $report = app(DisbursementReportService::class)->report(new CaseStudyReportFilters('2026-02-01', '2026-02-28'));

    expect($report['totals']['count'])->toBe(1)
        ->and(collect($report['totals']['currencies'])->pluck('total', 'currency')->all())->toBe(['USD' => '0.00', 'ILS' => '100.00']);
});

it('tells the governorate the corrected amount and keeps the proposal', function () {
    $account = Kit::account();
    [$letter, $studies] = sentProposals($account);
    $admin = AuthorizationHelpers::superAdmin();
    $this->actingAs($admin)->post(route('disbursements.approve', $studies[0]), ['amount' => '100.00', 'currency' => 'ILS'])
        ->assertSessionHasNoErrors();

    Edit::save($admin, $studies[0], Edit::money($admin, $studies[0], ['amount' => '80']))->assertSessionHasNoErrors();

    expect($studies[0]->fresh()->amount)->toBe('80.00')->and($studies[0]->fresh()->proposed_amount)->toBe('100.00');
    $this->flushSession();
    $this->actingAs($account)->get(route('governorate.letters.show', $letter->id))
        ->assertInertia(fn (Assert $page) => $page->where('letter.names.0.result', ['status' => 'changed', 'label' => 'عُدّل إلى 80 شيكل']));
});
