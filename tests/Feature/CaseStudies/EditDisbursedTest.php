<?php

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Models\BudgetFund;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use App\Services\Lookups\LookupMapCache;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    Kit::seedFunds();
    app(LookupMapCache::class)->forgetAll();
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));
});
afterEach(fn () => FakeViteManifest::remove());

/** @return array<string, mixed> the «updated» attributes of the newest study entry */
function changedAttributes(): array
{
    return Edit::updatedEntry(AuditLogName::CaseStudy->value)?->attribute_changes['attributes'] ?? [];
}

function switchedOffFund(string $name): BudgetFund
{
    return BudgetFund::query()->create(['name' => $name, 'sort_order' => 9, 'is_active' => false]);
}

/** @return array{0: int|null, 1: int|null} the stored fund and chosen governorate */
function storedLine(CaseStudy $study): array
{
    $fresh = $study->fresh();

    return [$fresh->budget_fund_id, $fresh->budget_governorate_id];
}

it('gives the edit page of a disbursed study its payment as a block of its own', function () {
    $governorate = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $fund = Kit::fund(Kit::CENTRAL);
    $study = Edit::paid('2026-12-05 09:17:31', governorate: $governorate, state: ['budget_fund_id' => $fund->id]);

    $this->actingAs(Edit::editor())->get(route('case-studies.edit', $study->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('case-studies/edit')
            ->where('disbursement.can_edit', true)
            ->where('disbursement.amount', '100.00')
            ->where('disbursement.currency', 'ILS')
            ->where('disbursement.currency_label', Currency::Ils->label())
            ->where('disbursement.budget_fund_id', $fund->id)
            ->where('disbursement.budget_governorate_id', null)
            ->where('disbursement.line', $fund->name)
            ->where('disbursement.governorate', $governorate->name)
            ->where('disbursement.disbursed_on', '2026-12-05')
            ->where('disbursement.letter', null)
            ->has('disbursement.seen')
            ->where('disbursement.budget.remaining', [])
            ->where('disbursement.budget.warning', null)
            ->where('disbursement.budget.funds', fn ($funds) => collect($funds)->pluck('id')->contains($fund->id))
            ->where('disbursement.budget.governorates', fn ($list) => collect($list)->pluck('id')->contains($other->id)
                && ! collect($list)->pluck('id')->contains($governorate->id))
            ->missing('study.values.amount')
            ->missing('study.values.currency'));
});

it('gives a pending study no payment block', function () {
    $study = CaseStudy::factory()->create();

    expect(Edit::block(Edit::editor(), $study))->toBeNull();
});

it('shows the money read-only to an editor who may not change it', function (string $missing) {
    $study = Edit::paid('2026-12-05 09:17:31');

    $block = Edit::block(Edit::editor(array_values(array_diff(Edit::MONEY, [$missing]))), $study);

    expect($block['can_edit'])->toBeFalse()
        ->and($block['amount'])->toBe('100.00')
        ->and($block['disbursed_on'])->toBe('2026-12-05');
})->with(['disbursements.approve', 'disbursements.revert']);

it('refuses money from a user without both disbursement permissions and writes nothing', function (string $missing) {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor(array_values(array_diff(Edit::MONEY, [$missing])));
    $money = Edit::money($user, $study, ['amount' => '150']);

    Edit::saveJson($user, $study, $money, ['case_description' => 'وصف معدّل'])->assertForbidden();

    expect($study->fresh()->amount)->toBe('100.00')
        ->and($study->fresh()->case_description)->toBe('وصف الحالة')
        ->and(Edit::updatedCount(AuditLogName::CaseStudy->value))->toBe(0);

    Edit::save($user, $study, data: ['case_description' => 'وصف معدّل'])->assertSessionHasNoErrors();

    expect($study->fresh()->case_description)->toBe('وصف معدّل')->and($study->fresh()->amount)->toBe('100.00');
})->with(['disbursements.approve', 'disbursements.revert']);

it('answers 403 before it validates the money', function () {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor(['case_studies.update']);

    Edit::saveJson($user, $study, ['amount' => 'abc'])->assertForbidden();
});

it('answers 404, never 403, for money sent to a study that is gone', function () {
    $deleted = Edit::paid('2026-12-05 09:17:31');
    $deleted->delete();
    $user = Edit::editor(['case_studies.update']);
    $money = ['amount' => '150', 'currency' => 'ILS'];

    Edit::saveJson($user, $deleted, $money)->assertNotFound();
    $this->actingAs($user)->putJson(route('case-studies.update', 999999), Edit::data() + $money)->assertNotFound();
});

it('lets an editor without the money permission change the data and keeps the payment to the second', function () {
    $payer = User::factory()->create();
    $study = Edit::paid('2026-12-05 09:17:31', governorate: Governorate::factory()->create(), state: [
        'budget_fund_id' => Kit::fund(Kit::CENTRAL)->id, 'disbursed_by' => $payer->id,
    ]);
    $editor = Edit::editor(['case_studies.update', 'case_studies.view']);
    $before = DataVersion::current();

    Edit::save($editor, $study, data: ['family_size' => '7'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('case-studies.show', $study->id))
        ->assertSessionHas('status', __('case_studies.updated'));

    $fresh = $study->fresh();
    expect($fresh->family_size)->toBe(7)
        ->and($fresh->amount)->toBe('100.00')
        ->and($fresh->currency)->toBe(Currency::Ils)
        ->and($fresh->budget_fund_id)->toBe(Kit::fund(Kit::CENTRAL)->id)
        ->and($fresh->disbursed_by)->toBe($payer->id)
        ->and($fresh->updated_by)->toBe($editor->id)
        ->and($fresh->status)->toBe(CaseStudyStatus::Disbursed)
        ->and(Edit::paidAt($study))->toBe(Edit::stored('2026-12-05 09:17:31'))
        ->and(array_keys(changedAttributes()))->toBe(['family_size'])
        ->and(DataVersion::current())->toBeGreaterThan($before);
});

it('keeps an empty payer empty and records the editor', function () {
    $study = Edit::paid('2026-12-05 09:17:31', state: ['disbursed_by' => null]);
    $user = Edit::editor();

    Edit::save($user, $study, Edit::money($user, $study, ['amount' => '150']))->assertSessionHasNoErrors();

    expect($study->fresh()->disbursed_by)->toBeNull()->and($study->fresh()->updated_by)->toBe($user->id);
});

it('writes the changed money and its old and new values into the audit, with no personal data', function () {
    $fund = Kit::fund(Kit::EMERGENCY);
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();
    $before = DataVersion::current();

    Edit::save($user, $study, Edit::money($user, $study, [
        'amount' => '150', 'currency' => 'USD', 'budget_fund_id' => $fund->id, 'disbursed_on' => '2026-12-03',
    ]))->assertSessionHasNoErrors();

    $entry = Edit::updatedEntry(AuditLogName::CaseStudy->value);
    expect($study->fresh()->amount)->toBe('150.00')
        ->and($study->fresh()->currency)->toBe(Currency::Usd)
        ->and($entry->subject_id)->toBe($study->id)
        ->and($entry->causer_id)->toBe($user->id)
        ->and($entry->attribute_changes['old']['amount'])->toEqual('100.00')
        ->and($entry->attribute_changes['attributes']['amount'])->toEqual('150.00')
        ->and($entry->attribute_changes['old']['currency'])->toBe('ILS')
        ->and($entry->attribute_changes['attributes']['currency'])->toBe('USD')
        ->and($entry->attribute_changes['attributes']['budget_fund_id'])->toEqual($fund->id)
        ->and($entry->attribute_changes['attributes'])->toHaveKey('disbursed_at')
        ->and($entry->properties['person_fields'])->toContain('full_name')
        ->and(DataVersion::current())->toBeGreaterThan($before);

    $logged = (string) json_encode([$entry->attribute_changes, $entry->properties], JSON_UNESCAPED_UNICODE);
    $person = $study->person;
    expect($logged)->not->toContain($person->full_name)
        ->not->toContain((string) $person->national_id)
        ->not->toContain((string) $person->phone_primary)
        ->not->toContain('اسم تجريبي للدراسة');
});

it('writes an entry for a snapshot change alone, by field name only', function () {
    $study = Edit::paid('2026-12-05 09:17:31');

    Edit::save(Edit::editor(), $study)->assertSessionHasNoErrors();

    $entry = Edit::updatedEntry(AuditLogName::CaseStudy->value);
    expect($entry)->not->toBeNull()
        ->and($entry->properties['person_fields'])->toContain('full_name', 'national_id', 'phone_primary')
        ->and((string) json_encode($entry->properties, JSON_UNESCAPED_UNICODE))->not->toContain($study->person->full_name);
});

it('writes no audit entry when nothing changed', function () {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();
    Edit::save($user, $study)->assertSessionHasNoErrors();
    Activity::query()->delete();

    Edit::save($user, $study, Edit::money($user, $study))->assertSessionHasNoErrors();

    expect(Edit::updatedCount(AuditLogName::CaseStudy->value))->toBe(0)
        ->and($study->fresh()->amount)->toBe('100.00')
        ->and(Edit::paidAt($study))->toBe(Edit::stored('2026-12-05 09:17:31'));
});

it('takes no half of the money', function (string $field) {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();
    $money = Edit::money($user, $study, ['amount' => '150']);
    unset($money[$field]);

    Edit::saveJson($user, $study, $money)->assertUnprocessable()->assertJsonValidationErrors($field);

    expect($study->fresh()->amount)->toBe('100.00');
})->with(['amount', 'currency', 'budget_fund_id', 'budget_governorate_id', 'disbursed_on', 'disbursement_seen']);

it('asks for everything else when one money field is sent alone', function () {
    $study = Edit::paid('2026-12-05 09:17:31');

    Edit::saveJson(Edit::editor(), $study, ['amount' => '150'])->assertUnprocessable()
        ->assertJsonValidationErrors(['currency', 'budget_fund_id', 'budget_governorate_id', 'disbursed_on', 'disbursement_seen']);

    expect($study->fresh()->amount)->toBe('100.00');
});

it('refuses a fund and a governorate together', function () {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();
    $money = Edit::money($user, $study, [
        'budget_fund_id' => Kit::fund(Kit::CENTRAL)->id, 'budget_governorate_id' => Governorate::factory()->create()->id,
    ]);

    Edit::saveJson($user, $study, $money)->assertUnprocessable()->assertJsonValidationErrors('budget_governorate_id');

    expect(storedLine($study))->toBe([null, null]);
});

it('stores an amount typed the way the disbursement dialog takes it', function (string $typed, string $stored) {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();

    Edit::save($user, $study, Edit::money($user, $study, ['amount' => $typed]))->assertSessionHasNoErrors();

    expect($study->fresh()->amount)->toBe($stored);
})->with([
    'Arabic digits and mark' => ['١٥٠٫٥', '150.50'],
    'thousands separator' => ['1,500', '1500.00'],
]);

it('refuses a bad amount', function (string $typed) {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();

    Edit::saveJson($user, $study, Edit::money($user, $study, ['amount' => $typed]))
        ->assertUnprocessable()->assertJsonValidationErrors('amount');

    expect($study->fresh()->amount)->toBe('100.00');
})->with(['empty' => [''], 'zero' => ['0'], 'negative' => ['-5'], 'three decimals' => ['1.234'], 'too big' => ['10000000000']]);

it('refuses a payment that was read before it changed', function (array $change) {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();
    $money = Edit::money($user, $study, ['amount' => '120']);
    $study->forceFill($change)->save();
    $amount = $study->fresh()->amount;

    Edit::saveJson($user, $study, $money)->assertUnprocessable()
        ->assertJsonPath('errors.status.0', __('case_studies.errors.disbursement_changed'));

    expect($study->fresh()->amount)->toBe($amount)->and(Edit::updatedCount(AuditLogName::CaseStudy->value))->toBe(0);
})->with([
    'amount' => [['amount' => '150']],
    'currency' => [['currency' => 'USD']],
    'fund' => fn () => ['budget_fund_id' => Kit::fund(Kit::CENTRAL)->id],
    'chosen governorate' => fn () => ['budget_governorate_id' => Governorate::factory()->create()->id],
    'moment' => [['disbursed_at' => '2026-12-06 08:00:00']],
]);

it('saves the text of a form opened before a new payment but refuses its old money', function () {
    $study = Edit::paid('2026-12-05 09:17:31', governorate: Governorate::factory()->create());
    $clerk = Edit::clerk();
    $money = Edit::money($clerk, $study, ['amount' => '120']);
    Edit::payAgain($clerk, $study, '150');

    Edit::save($clerk, $study, data: ['case_description' => 'وصف معدّل'])->assertSessionHasNoErrors();
    Edit::saveJson($clerk, $study, $money)->assertUnprocessable()
        ->assertJsonPath('errors.status.0', __('case_studies.errors.disbursement_changed'));

    expect($study->fresh()->amount)->toBe('150.00')->and($study->fresh()->case_description)->toBe('وصف معدّل');
});

it('refuses money from a form opened before the study was reverted', function () {
    $study = Edit::paid('2026-12-05 09:17:31', governorate: Governorate::factory()->create());
    $clerk = Edit::clerk();
    $money = Edit::money($clerk, $study, ['amount' => '120']);
    $this->actingAs($clerk)->post(route('disbursements.revert', $study->id), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();

    Edit::saveJson($clerk, $study, $money)->assertUnprocessable()
        ->assertJsonPath('errors.status.0', __('case_studies.errors.money_not_disbursed'));

    expect($study->fresh()->amount)->toBeNull()->and($study->fresh()->disbursed_at)->toBeNull();
});

it('refuses a payment day that cannot be', function (string $day, ?string $message) {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();
    $response = Edit::saveJson($user, $study, Edit::money($user, $study, ['disbursed_on' => $day]))
        ->assertUnprocessable()->assertJsonValidationErrors('disbursed_on');

    $message === null || $response->assertJsonPath('errors.disbursed_on.0', __($message));
    expect(Edit::paidAt($study))->toBe(Edit::stored('2026-12-05 09:17:31'));
})->with([
    'empty' => ['', 'case_study_import.errors.date_required'],
    'no such month' => ['2026-13-01', null],
    'the last century' => ['1999-12-31', null],
    'the first refused day' => ['2000-01-01', null],
    'tomorrow' => ['2026-12-27', 'case_study_import.errors.date_future'],
]);

it('judges today in the business zone, not in UTC', function () {
    $this->travelTo('2026-12-26 22:30:00');
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();

    Edit::saveJson($user, $study, Edit::money($user, $study, ['disbursed_on' => '2026-12-28']))
        ->assertUnprocessable()->assertJsonValidationErrors('disbursed_on');
    Edit::save($user, $study, Edit::money($user, $study, ['disbursed_on' => '2026-12-27']))->assertSessionHasNoErrors();

    // Midday of the 27th has not come yet, so the moment is now.
    expect(Edit::paidAt($study))->toBe('2026-12-26 22:30:00');
});

it('never stores a payment in the future when the day becomes today', function () {
    $this->travelTo(Edit::local('2026-12-26 09:00:00'));
    $study = Edit::paid('2026-12-25 09:00:00');
    $user = Edit::editor();

    Edit::save($user, $study, Edit::money($user, $study, ['disbursed_on' => '2026-12-26']))->assertSessionHasNoErrors();

    expect(Edit::paidAt($study))->toBe(Edit::stored('2026-12-26 09:00:00'));
});

it('puts a new day at its midday in the business zone and logs the move', function () {
    $study = Edit::paid('2026-12-05 09:17:31');
    $user = Edit::editor();

    Edit::save($user, $study, Edit::money($user, $study, ['disbursed_on' => '2026-12-03']))->assertSessionHasNoErrors();

    expect(Edit::paidAt($study))->toBe(Edit::stored('2026-12-03 12:00:00'))
        ->and(changedAttributes())->toHaveKey('disbursed_at');
});

it('shows the business day of a late payment and keeps the exact moment on a save of the same day', function () {
    $study = Edit::paid('2026-12-05 09:17:31', state: ['disbursed_at' => '2026-11-30 22:30:00']);
    $user = Edit::editor();
    $money = Edit::money($user, $study);

    expect($money['disbursed_on'])->toBe('2026-12-01');

    Edit::save($user, $study, $money)->assertSessionHasNoErrors();

    expect(Edit::paidAt($study))->toBe('2026-11-30 22:30:00');
});

it('moves the payment between a fund, another governorate and the own line', function (string $from, string $to) {
    $own = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $fund = Kit::fund(Kit::CENTRAL);
    $lines = ['own' => [null, null], 'fund' => [$fund->id, null], 'other' => [null, $other->id]];
    [$fundId, $chosen] = $lines[$from];
    $study = Edit::paid('2026-12-05 09:17:31', governorate: $own, state: ['budget_fund_id' => $fundId, 'budget_governorate_id' => $chosen]);
    $user = Edit::editor();

    Edit::save($user, $study, Edit::money($user, $study, ['budget_fund_id' => $lines[$to][0], 'budget_governorate_id' => $lines[$to][1]]))
        ->assertSessionHasNoErrors();

    expect(storedLine($study))->toBe($lines[$to]);
})->with([
    ['fund', 'other'], ['other', 'own'], ['own', 'fund'], ['fund', 'own'], ['other', 'fund'], ['own', 'other'],
]);

it('keeps the switched-off fund a study is charged to, offers it marked, and takes no other one', function () {
    $current = switchedOffFund('صندوق موقوف');
    $other = switchedOffFund('صندوق موقوف آخر');
    $study = Edit::paid('2026-12-05 09:17:31', state: ['budget_fund_id' => $current->id]);
    $user = Edit::editor();

    $block = Edit::block($user, $study);
    expect($block['budget_fund_id'])->toBe($current->id)
        ->and(collect($block['budget']['funds'])->firstWhere('id', $current->id)['name'])->toBe($current->name.' (معطّلة)')
        ->and(collect($block['budget']['funds'])->pluck('id'))->not->toContain($other->id);

    Edit::save($user, $study, Edit::money($user, $study, ['amount' => '120']))->assertSessionHasNoErrors();
    expect($study->fresh()->budget_fund_id)->toBe($current->id)->and($study->fresh()->amount)->toBe('120.00');

    Edit::saveJson($user, $study, Edit::money($user, $study, ['budget_fund_id' => $other->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('budget_fund_id');

    $active = Kit::fund(Kit::CENTRAL);
    Edit::save($user, $study, Edit::money($user, $study, ['budget_fund_id' => $active->id]))->assertSessionHasNoErrors();
    expect($study->fresh()->budget_fund_id)->toBe($active->id);
});

it('keeps the switched-off governorate a study is charged to and takes no other one', function () {
    $current = Governorate::factory()->create(['is_active' => false]);
    $other = Governorate::factory()->create(['is_active' => false]);
    $study = Edit::paid('2026-12-05 09:17:31', governorate: Governorate::factory()->create(), state: ['budget_governorate_id' => $current->id]);
    $user = Edit::editor();

    $listed = collect(Edit::block($user, $study)['budget']['governorates']);
    expect($listed->firstWhere('id', $current->id)['name'])->toBe($current->name.' (معطّلة)')
        ->and($listed->pluck('id'))->not->toContain($other->id);

    Edit::save($user, $study, Edit::money($user, $study, ['amount' => '120']))->assertSessionHasNoErrors();
    expect($study->fresh()->budget_governorate_id)->toBe($current->id);

    Edit::saveJson($user, $study, Edit::money($user, $study, ['budget_governorate_id' => $other->id]))
        ->assertUnprocessable()->assertJsonValidationErrors('budget_governorate_id');
});

it('reads a stored line equal to the own governorate as the own line', function () {
    $own = Governorate::factory()->create();
    $study = Edit::paid('2026-12-05 09:17:31', governorate: $own, state: ['budget_governorate_id' => $own->id]);
    $user = Edit::editor();

    $block = Edit::block($user, $study);
    expect($block['budget_governorate_id'])->toBeNull()
        ->and(collect($block['budget']['governorates'])->pluck('id'))->not->toContain($own->id);

    Edit::save($user, $study, data: ['case_description' => 'وصف معدّل'])->assertSessionHasNoErrors();

    expect(changedAttributes())->not->toHaveKey('budget_governorate_id')
        ->and($study->fresh()->budget_governorate_id)->toBe($own->id);
});

it('stores a chosen own governorate as no chosen line', function () {
    $own = Governorate::factory()->create();
    $study = Edit::paid('2026-12-05 09:17:31', governorate: $own);
    $user = Edit::editor();

    Edit::save($user, $study, Edit::money($user, $study, ['budget_governorate_id' => $own->id, 'amount' => '120']))
        ->assertSessionHasNoErrors();

    expect(storedLine($study))->toBe([null, null])->and(changedAttributes())->not->toHaveKey('budget_governorate_id');
});

it('leaves a disbursed study without a governorate without one', function () {
    $governorate = Governorate::factory()->create();
    $study = Edit::paid('2026-12-05 09:17:31', amount: '250.00');
    $study->person->update(['governorate_id' => $governorate->id]);

    Edit::save(Edit::editor(), $study, data: ['case_description' => 'وصف معدّل'])->assertSessionHasNoErrors();

    $sheet = app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth(2026, 12), Currency::Ils));
    $row = collect($sheet['rows'])->firstWhere('key', Kit::governorateLine($governorate->id)->key());
    expect($study->fresh()->governorate_id)->toBeNull()->and($row['spent'] ?? '0.00')->toBe('0.00');
});

it('keeps the governorate, sector and region of a study whose person moved since', function () {
    $sector = Sector::factory()->create();
    $region = Region::factory()->create(['sector_id' => $sector->id]);
    $old = Governorate::query()->findOrFail($sector->governorate_id);
    app(LookupMapCache::class)->forgetAll();
    $study = Edit::paid('2026-12-05 09:17:31', governorate: $old, state: ['person_snapshot' => [
        'full_name' => 'اسم تجريبي', 'gender' => 'male', 'marital_status' => 'married',
        'governorate' => $old->name, 'sector' => $sector->name, 'region' => $region->name,
    ]]);
    $study->person->update(['governorate_id' => Governorate::factory()->create()->id, 'sector_id' => null, 'region_id' => null]);
    $user = Edit::editor();

    Edit::save($user, $study, Edit::money($user, $study, ['amount' => '150']))->assertSessionHasNoErrors();

    $fresh = $study->fresh();
    expect($fresh->governorate_id)->toBe($old->id)
        ->and($fresh->person_snapshot['governorate'])->toBe($old->name)
        ->and($fresh->person_snapshot['sector'])->toBe($sector->name)
        ->and($fresh->person_snapshot['region'])->toBe($region->name);
});

it('shows the line and only the day of the payment on the study page', function () {
    $fund = Kit::fund(Kit::CENTRAL);
    $governorate = Governorate::factory()->create();
    $study = Edit::paid('2026-12-05 12:00:00', governorate: $governorate, state: ['budget_fund_id' => $fund->id]);
    $own = Edit::paid('2026-12-05 12:00:00', governorate: $governorate);

    $this->actingAs(Edit::editor())->get(route('case-studies.show', $study->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('study.disbursement.line', $fund->name)
            ->where('study.disbursement.at', '05-12-2026')
            ->where('study.governorate_id', $governorate->id));
    $this->get(route('case-studies.show', $own->id))
        ->assertInertia(fn (Assert $page) => $page->where('study.disbursement.line', $governorate->name));
});

it('shows only the day of the payment on the approval card', function () {
    $study = Edit::paid('2026-12-05 12:00:00');

    $this->actingAs(Edit::editor(['disbursements.view']))->get(route('disbursements.show', $study->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('card.disbursed.at', '05-12-2026'));
});

it('limits the edit page and the save', function () {
    expect(Route::getRoutes()->getByName('case-studies.edit')->gatherMiddleware())->toContain('throttle:details')
        ->and(Route::getRoutes()->getByName('case-studies.update')->gatherMiddleware())->toContain('throttle:disbursement-write');
});
