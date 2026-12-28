<?php

use App\Enums\AuditLogName;
use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\PersonRole;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Services\Audit\AuditRowPresenter;
use App\Services\Correspondences\CorrespondenceDocumentService;
use App\Services\Lookups\LookupMapCache;
use App\Services\Pdf\CorrespondencePhraseBuilder;
use App\Services\Pdf\CorrespondenceRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Kit::seedFunds();
    app(LookupMapCache::class)->forgetAll();
    $this->travelTo(Edit::local('2026-12-05 08:00:00'));
    $this->clerk = Edit::clerk();
});
afterEach(fn () => FakeViteManifest::remove());

/** @param  array<string, mixed>  $state */
function paidOnTheFifth(string $amount = '100.00', array $state = []): CaseStudy
{
    return Edit::paid('2026-12-05 09:00:00', $amount, state: $state);
}

function letterAt(object $test, string $at, CaseStudy ...$studies): Correspondence
{
    $test->travelTo(Edit::local($at));

    return Edit::letter($test->clerk, ...$studies);
}

/** @param  array<string, mixed>  $changes */
function correct(User $clerk, CaseStudy $study, array $changes = [], array $data = [])
{
    return Edit::save($clerk, $study, Edit::money($clerk, $study, $changes), $data);
}

function currentLetterId(CaseStudy $study): ?int
{
    return app(CorrespondenceRepository::class)->currentLetters([(int) $study->id])[(int) $study->id]['id'] ?? null;
}

function refusesASecondLetter(object $test, CaseStudy $study): void
{
    $test->actingAs($test->clerk)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]])
        ->assertSessionHasErrors('study_ids');
}

it('writes the new amount into the current letter under the same number and date', function () {
    $study = Edit::paid('2026-12-05 09:17:31');
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $before = Edit::row($letter);
    $this->travelTo(Edit::local('2026-12-05 11:00:00'));

    correct($this->clerk, $study, ['amount' => '150'])
        ->assertSessionHas('status', __('case_studies.updated_letter', ['letter' => Edit::number($letter)]));

    $after = Edit::row($letter);
    expect(Edit::paidAt($study))->toBe(Edit::stored('2026-12-05 09:17:31'))
        ->and(Edit::line($letter, $study)->amount)->toBe('150.00')
        ->and($after['total_amount'])->toBe('150.00');
    foreach (['outgoing_number', 'outgoing_year', 'letter_date', 'governorate_id', 'recipient_name', 'recipient_title', 'signatory_name', 'signatory_title', 'created_at', 'created_by', 'studies_count'] as $column) {
        expect($after[$column])->toBe($before[$column]);
    }
    expect(Correspondence::query()->count())->toBe(1)->and(currentLetterId($study))->toBe($letter->id);
    refusesASecondLetter($this, $study);
});

it('prints the new amount from the refreshed letter', function () {
    $study = paidOnTheFifth();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    correct($this->clerk, $study, ['amount' => '150'])->assertSessionHasNoErrors();

    $html = app(CorrespondenceRenderer::class)->html(app(CorrespondenceDocumentService::class)->data($letter->fresh()));

    expect($html)->toContain('150')->and($letter->fresh()->total_amount)->toBe('150.00');
    $this->actingAs($this->clerk)->get(route('correspondences.pdf', $letter->id))->assertOk();
});

it('keeps an individual letter current when only the day moves past its creation, and drops it at the next payment', function () {
    $study = Edit::paid('2026-12-05 09:00:00');
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $before = Edit::row($letter);
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));

    correct($this->clerk, $study, ['disbursed_on' => '2026-12-10'])->assertSessionHasNoErrors();

    expect(Edit::paidAt($study))->toBe(Edit::stored('2026-12-10 12:00:00'))
        ->and(currentLetterId($study))->toBe($letter->id)
        ->and(Edit::row($letter)['updated_at'])->toBe(Edit::stored('2026-12-26 10:00:00'))
        ->and(Edit::row($letter)['created_at'])->toBe($before['created_at']);
    refusesASecondLetter($this, $study);

    $this->travelTo(Edit::local('2026-12-27 10:00:00'));
    Edit::payAgain($this->clerk, $study, '100');

    expect(currentLetterId($study))->toBeNull();
});

it('refuses to move a study of a group letter past the letter day and writes nothing', function () {
    $first = paidOnTheFifth();
    $second = paidOnTheFifth('200.00');
    $letter = letterAt($this, '2026-12-05 09:30:00', $first, $second);
    $before = Edit::row($letter);
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));

    $response = Edit::saveJson($this->clerk, $first, Edit::money($this->clerk, $first, ['amount' => '150', 'disbursed_on' => '2026-12-10']))
        ->assertUnprocessable()->assertJsonValidationErrors('disbursed_on');

    expect($response->json('errors.disbursed_on.0'))->toContain(Edit::number($letter))->toContain('05-12-2026')
        ->and($first->fresh()->amount)->toBe('100.00')
        ->and(Edit::paidAt($first))->toBe(Edit::stored('2026-12-05 09:00:00'))
        ->and(Edit::row($letter))->toBe($before)
        ->and(Edit::line($letter, $first)->amount)->toBe('100.00');
});

it('raises a group total by the difference and leaves the other lines alone', function () {
    $first = paidOnTheFifth();
    $second = paidOnTheFifth('200.00');
    $third = paidOnTheFifth('300.00');
    $letter = letterAt($this, '2026-12-05 09:30:00', $first, $second, $third);
    $secondLine = (array) Edit::line($letter, $second);
    $thirdLine = (array) Edit::line($letter, $third);

    correct($this->clerk, $first, ['amount' => '150'])
        ->assertSessionHas('status', __('case_studies.updated_letter', ['letter' => Edit::number($letter)]));

    expect($letter->fresh()->total_amount)->toBe('650.00')
        ->and((array) Edit::line($letter, $second))->toBe($secondLine)
        ->and((array) Edit::line($letter, $third))->toBe($thirdLine)
        ->and($letter->fresh()->reason)->toBeNull();
});

it('takes the total over a sibling that was reverted after the letter', function () {
    $first = paidOnTheFifth();
    $second = paidOnTheFifth('200.00');
    $third = paidOnTheFifth('300.00');
    $letter = letterAt($this, '2026-12-05 09:30:00', $first, $second, $third);
    $this->actingAs($this->clerk)->post(route('disbursements.revert', $second->id), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();

    correct($this->clerk, $first, ['amount' => '150'])->assertSessionHasNoErrors();

    expect($letter->fresh()->total_amount)->toBe('650.00')->and(Edit::line($letter, $second)->amount)->toBe('200.00');
});

it('does not make a group letter current again for a sibling that was paid anew', function () {
    $first = paidOnTheFifth(state: ['governorate_id' => Governorate::factory()->create()->id]);
    $second = paidOnTheFifth('200.00', ['governorate_id' => Governorate::factory()->create()->id]);
    $letter = letterAt($this, '2026-12-05 09:30:00', $first, $second);
    $this->travelTo(Edit::local('2026-12-10 10:00:00'));
    Edit::payAgain($this->clerk, $second, '200');
    $secondLine = (array) Edit::line($letter, $second);
    $this->travelTo(Edit::local('2026-12-12 10:00:00'));

    correct($this->clerk, $first, ['amount' => '150'])->assertSessionHasNoErrors();

    expect($letter->fresh()->total_amount)->toBe('350.00')
        ->and((array) Edit::line($letter, $second))->toBe($secondLine)
        ->and(currentLetterId($second))->toBeNull();
    $this->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$second->id]])->assertSessionHasNoErrors();
});

it('never stores a day later than the moment of a letter made that day', function () {
    $study = Edit::paid('2026-12-03 09:00:00');
    $letter = letterAt($this, '2026-12-05 09:05:00', $study);
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));

    correct($this->clerk, $study, ['disbursed_on' => '2026-12-05'])->assertSessionHasNoErrors();

    expect(Edit::paidAt($study))->toBe(Edit::stored('2026-12-05 09:05:00'))->and(currentLetterId($study))->toBe($letter->id);
});

it('brings the old letter back with the new amount when the true day is put back', function (bool $newer) {
    $study = paidOnTheFifth(state: ['governorate_id' => Governorate::factory()->create()->id]);
    $old = letterAt($this, '2026-12-05 09:05:00', $study);
    $this->travelTo(Edit::local('2026-12-10 10:00:00'));
    Edit::payAgain($this->clerk, $study, '150');
    $later = $newer ? letterAt($this, '2026-12-10 10:05:00', $study) : null;
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));

    correct($this->clerk, $study, ['disbursed_on' => '2026-12-05'])->assertSessionHasNoErrors();

    $current = $later ?? $old;
    expect(Edit::paidAt($study))->toBe(Edit::stored('2026-12-05 09:05:00'))
        ->and(currentLetterId($study))->toBe($current->id)
        ->and(Edit::line($current, $study)->amount)->toBe('150.00')
        ->and($old->fresh()->total_amount)->toBe($newer ? '100.00' : '150.00');
    refusesASecondLetter($this, $study);
})->with(['no newer letter' => [false], 'a newer letter stays current' => [true]]);

it('takes a returning group letter up to the new amount of the study', function () {
    $first = paidOnTheFifth(state: ['governorate_id' => Governorate::factory()->create()->id]);
    $second = paidOnTheFifth('200.00');
    $letter = letterAt($this, '2026-12-05 09:05:00', $first, $second);
    $this->travelTo(Edit::local('2026-12-10 10:00:00'));
    Edit::payAgain($this->clerk, $first, '150');
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));

    correct($this->clerk, $first, ['disbursed_on' => '2026-12-05'])->assertSessionHasNoErrors();

    expect(Edit::line($letter, $first)->amount)->toBe('150.00')->and($letter->fresh()->total_amount)->toBe('350.00');
});

it('refuses a day that would bring back a group letter in another currency', function () {
    $first = paidOnTheFifth(state: ['governorate_id' => Governorate::factory()->create()->id]);
    $second = paidOnTheFifth('200.00');
    $letter = letterAt($this, '2026-12-05 09:05:00', $first, $second);
    $this->travelTo(Edit::local('2026-12-10 10:00:00'));
    Edit::payAgain($this->clerk, $first, '40', 'USD');
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));
    $before = Edit::row($letter);

    Edit::saveJson($this->clerk, $first, Edit::money($this->clerk, $first, ['disbursed_on' => '2026-12-05']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.disbursed_on.0', __('case_studies.errors.letter_day_currency', ['letter' => Edit::number($letter)]));

    expect(Edit::paidAt($first))->toBe(Edit::stored('2026-12-10 10:00:00'))->and(Edit::row($letter))->toBe($before);
});

it('changes the currency of an individual letter with its study', function () {
    $study = paidOnTheFifth();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);

    correct($this->clerk, $study, ['currency' => 'USD'])->assertSessionHasNoErrors();

    expect($letter->fresh()->currency)->toBe(Currency::Usd)
        ->and(Edit::line($letter, $study)->currency)->toBe('USD')
        ->and($letter->fresh()->total_amount)->toBe('100.00');
});

it('refuses a currency change of one study of a group letter', function () {
    $first = paidOnTheFifth();
    $second = paidOnTheFifth('200.00');
    $letter = letterAt($this, '2026-12-05 09:30:00', $first, $second);
    $before = Edit::row($letter);

    Edit::saveJson($this->clerk, $first, Edit::money($this->clerk, $first, ['currency' => 'USD']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.currency.0', __('case_studies.errors.letter_currency', ['letter' => Edit::number($letter)]));

    expect($first->fresh()->currency)->toBe(Currency::Ils)->and(Edit::row($letter))->toBe($before)
        ->and(Edit::line($letter, $first)->currency)->toBe('ILS');
});

it('refreshes a letter made while the form was open', function () {
    $study = paidOnTheFifth();
    $money = Edit::money($this->clerk, $study, ['amount' => '150']);
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);

    Edit::save($this->clerk, $study, $money)->assertSessionHasNoErrors();

    expect(Edit::line($letter, $study)->amount)->toBe('150.00')->and($letter->fresh()->total_amount)->toBe('150.00');
});

it('refreshes the letter of a study that was approved while its pending form was open', function () {
    $study = CaseStudy::factory()->create([
        'governorate_id' => Governorate::factory()->create()->id, 'sender_type' => 'other', 'sender_name' => 'جهة تجريبية',
    ]);
    $this->actingAs($this->clerk)->post(route('disbursements.approve', $study->id), ['amount' => '100', 'currency' => 'ILS'])->assertSessionHasNoErrors();
    $letter = Edit::letter($this->clerk, $study->fresh());

    Edit::save($this->clerk, $study, data: ['case_description' => 'وصف معدّل'])->assertSessionHasNoErrors();

    expect($study->fresh()->amount)->toBe('100.00')->and($letter->fresh()->reason)->toBe('الوضع التالي: وصف معدّل');
});

it('takes the new personal data into the line and names the field without the number', function () {
    $study = paidOnTheFifth();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $phone = '0599'.'000111';
    $study->person->update(['phone_primary' => $phone]);

    Edit::save($this->clerk, $study, data: ['case_description' => 'وصف معدّل'])->assertSessionHasNoErrors();

    $entry = Edit::updatedEntry(AuditLogName::CaseStudy->value);
    expect($study->fresh()->person_snapshot['phone_primary'])->toBe($phone)
        ->and(Edit::line($letter, $study)->phone)->toBe($phone)
        ->and($entry->properties['person_fields'])->toContain('phone_primary')
        ->and((string) json_encode([$entry->properties, $entry->attribute_changes]))->not->toContain($phone);
});

it('writes a letter entry with the money and the field names, and no personal data', function () {
    $study = paidOnTheFifth(state: ['case_description' => 'يعاني من مرض']);
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);

    correct($this->clerk, $study, ['amount' => '150', 'currency' => 'USD'], ['case_description' => 'يعاني من فقر'])->assertSessionHasNoErrors();

    $entry = Edit::updatedEntry(AuditLogName::Correspondence->value);
    expect($entry->subject_id)->toBe($letter->id)
        ->and($entry->causer_id)->toBe($this->clerk->id)
        ->and($entry->attribute_changes['attributes']['total_amount'])->toEqual('150.00')
        ->and($entry->attribute_changes['old']['total_amount'])->toEqual('100.00')
        ->and($entry->attribute_changes['attributes']['amount'])->toEqual('150.00')
        ->and($entry->attribute_changes['attributes']['currency'])->toBe('USD')
        ->and($entry->attribute_changes['attributes']['reason'])->toBe('فقر')
        ->and($entry->properties['case_study_id'])->toEqual($study->id)
        ->and($entry->properties['person_fields'])->toContain('full_name');

    $logged = (string) json_encode([$entry->properties, $entry->attribute_changes], JSON_UNESCAPED_UNICODE);
    expect($logged)->not->toContain($study->person->full_name)->not->toContain((string) $study->person->national_id)
        ->not->toContain((string) $study->person->phone_primary);

    // The audit screen names every field in Arabic, the lists of personal field names included.
    foreach ([$entry, Edit::updatedEntry(AuditLogName::CaseStudy->value)] as $each) {
        $presented = app(AuditRowPresenter::class)->forScreen($each);
        foreach ([...array_column($presented['changes'], 'field'), ...$presented['details']] as $text) {
            expect($text)->not->toMatch('/[a-z]{3,}_[a-z]+|\b[a-z]{4,}\b/');
        }
    }
});

it('keeps a line gender the registry and the snapshot do not have', function (?string $snapshotGender) {
    $study = paidOnTheFifth(state: ['person_snapshot' => [
        'full_name' => 'اسم تجريبي', 'national_id' => 'x', 'gender' => 'female', 'marital_status' => 'married',
    ]]);
    $study->person->update(['gender' => null]);
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $study->update(['person_snapshot' => ['full_name' => 'اسم تجريبي', 'national_id' => 'x', 'gender' => $snapshotGender, 'marital_status' => 'married']]);

    correct($this->clerk, $study, ['amount' => '150'])->assertSessionHasNoErrors();

    expect(Edit::line($letter, $study)->gender)->toBe(Gender::Female->value)->and(Edit::line($letter, $study)->amount)->toBe('150.00');
})->with(['the snapshot says female' => ['female'], 'the snapshot lost it' => [null]]);

it('keeps the letter\'s id when the new one is too long for the line, instead of failing', function () {
    $study = paidOnTheFifth();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $study->person->update(['national_id' => null, 'national_id_raw' => str_repeat('x', 25), 'id_status' => IdStatus::InvalidFormat]);

    correct($this->clerk, $study, ['amount' => '150'])->assertSessionHasNoErrors();

    // The study now has no printable id, and that never empties what the letter holds.
    expect(Edit::line($letter, $study)->national_id)->toBe($study->person_snapshot['national_id'])
        ->and(Edit::line($letter, $study)->amount)->toBe('150.00');
});

it('rewrites the reason only while the letter still holds the text made from the old description', function () {
    $study = paidOnTheFifth(state: ['case_description' => 'يعاني من مرض']);
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    expect($letter->fresh()->reason)->toBe('مرض');

    Edit::save($this->clerk, $study, data: ['case_description' => 'يعاني من فقر'])->assertSessionHasNoErrors();
    expect($letter->fresh()->reason)->toBe('فقر');

    Edit::save($this->clerk, $study, data: ['case_description' => ''])->assertSessionHasNoErrors();
    expect($letter->fresh()->reason)->toBe(CorrespondencePhraseBuilder::DEFAULT_REASON);

    $letter->forceFill(['reason' => 'سبب مكتوب باليد'])->save();
    correct($this->clerk, $study, ['amount' => '150'], ['case_description' => 'يعاني من دين'])->assertSessionHasNoErrors();

    expect($letter->fresh()->reason)->toBe('سبب مكتوب باليد')->and($letter->fresh()->total_amount)->toBe('150.00');
});

it('leaves the letter of a reverted payment alone when the pending study is edited', function () {
    $study = paidOnTheFifth('300.00', ['governorate_id' => Governorate::factory()->create()->id]);
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $this->actingAs($this->clerk)->post(route('disbursements.revert', $study->id), ['reason' => 'سبب التراجع'])->assertSessionHasNoErrors();
    $row = Edit::row($letter);
    $line = (array) Edit::line($letter, $study);
    $study->person->update(['full_name' => 'اسم آخر بعد الكتابة']);

    Edit::save($this->clerk, $study, data: ['case_description' => 'وصف معدّل'])->assertSessionHasNoErrors();

    expect(Edit::row($letter))->toBe($row)->and((array) Edit::line($letter, $study))->toBe($line)
        ->and(Edit::updatedCount(AuditLogName::Correspondence->value))->toBe(0);
});

it('leaves the letter alone when nothing it prints changed', function () {
    $study = paidOnTheFifth(state: ['budget_fund_id' => Kit::fund(Kit::CENTRAL)->id]);
    // The first save writes the snapshot as the registry has it, so the letter made next already prints it.
    Edit::save($this->clerk, $study)->assertSessionHasNoErrors();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $row = Edit::row($letter);
    $line = (array) Edit::line($letter, $study);
    $this->travelTo(Edit::local('2026-12-05 11:00:00'));

    correct($this->clerk, $study, ['budget_fund_id' => null])
        ->assertSessionHas('status', __('case_studies.updated'));

    expect($study->fresh()->budget_fund_id)->toBeNull()
        ->and(Edit::row($letter))->toBe($row)
        ->and((array) Edit::line($letter, $study))->toBe($line)
        ->and(Edit::updatedCount(AuditLogName::Correspondence->value))->toBe(0);
});

it('names the refreshed letter to an editor who cannot view letters, also in the edit page', function () {
    $study = paidOnTheFifth();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $editor = Edit::editor();

    expect(Edit::block($editor, $study)['letter'])->toBe(['number' => Edit::number($letter), 'shared' => false]);
    correct($editor, $study, ['amount' => '150'])
        ->assertSessionHas('status', __('case_studies.updated_letter', ['letter' => Edit::number($letter)]));
});

it('says that a letter covers other studies', function () {
    $first = paidOnTheFifth();
    $second = paidOnTheFifth('200.00');
    $letter = letterAt($this, '2026-12-05 09:30:00', $first, $second);

    expect(Edit::block($this->clerk, $first)['letter'])->toBe(['number' => Edit::number($letter), 'shared' => true]);
});

it('saves a paid study that has no letter', function () {
    $study = paidOnTheFifth();

    correct($this->clerk, $study, ['amount' => '150'])->assertSessionHas('status', __('case_studies.updated'));

    expect($study->fresh()->amount)->toBe('150.00')->and(Correspondence::query()->count())->toBe(0);
});

/** Writes a column of the study's row on the letter, as the letter's own page would. */
function typeOnLine(Correspondence $letter, CaseStudy $study, array $values): void
{
    DB::table('correspondence_case_studies')->where('id', Edit::line($letter, $study)->id)->update($values);
}

it('changes the role on the letter only while it is still the one the system put there', function (?string $registry, ?string $before, ?string $held, ?string $now, ?string $expected) {
    $study = paidOnTheFifth(state: ['task_title' => $before]);
    $study->update(['person_snapshot' => [...$study->person_snapshot, 'task_title' => $before]]);
    if ($registry !== null) {
        PersonRole::factory()->create(['person_id' => $study->person_id, 'title' => $registry]);
    }
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    typeOnLine($letter, $study, ['task' => $held]);

    Edit::save($this->clerk, $study, data: ['task_title' => $now])->assertSessionHasNoErrors();

    expect(Edit::line($letter, $study)->task)->toBe($expected);
})->with([
    'never set' => [null, null, null, 'صفة جديدة', 'صفة جديدة'],
    'still the old role of the study' => [null, 'صفة قديمة', 'صفة قديمة', 'صفة جديدة', 'صفة جديدة'],
    'still the registry role' => ['صفة السجل', null, 'صفة السجل', 'صفة جديدة', 'صفة جديدة'],
    'typed on the letter' => ['صفة السجل', 'صفة قديمة', 'صفة مكتوبة', 'صفة جديدة', 'صفة مكتوبة'],
    'emptied on purpose' => [null, 'صفة قديمة', '', 'صفة جديدة', ''],
    'the study lost its role' => ['صفة السجل', 'صفة قديمة', 'صفة قديمة', null, 'صفة السجل'],
    'the study role did not change' => [null, 'صفة قديمة', 'صفة مكتوبة', 'صفة قديمة', 'صفة مكتوبة'],
]);

it('keeps a role typed on the letter through an edit of the amount', function () {
    $study = paidOnTheFifth();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    typeOnLine($letter, $study, ['task' => 'صفة مكتوبة']);

    correct($this->clerk, $study, ['amount' => '150'])->assertSessionHasNoErrors();

    expect(Edit::line($letter, $study)->task)->toBe('صفة مكتوبة')->and(Edit::line($letter, $study)->amount)->toBe('150.00');
});

it('never empties the phone or the id on the letter when the study has none', function () {
    $study = paidOnTheFifth();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $line = (array) Edit::line($letter, $study);
    $study->person->update(['national_id' => null, 'national_id_raw' => null, 'phone_primary' => null]);
    $study->update(['person_snapshot' => [...$study->person_snapshot, 'phone_primary' => null]]);

    correct($this->clerk, $study, ['amount' => '150'])->assertSessionHasNoErrors();

    expect(Edit::line($letter, $study)->national_id)->toBe($line['national_id'])
        ->and(Edit::line($letter, $study)->phone)->toBe($line['phone']);
});

it('asks for a new print when only the id or the phone of an individual letter changed', function () {
    $study = paidOnTheFifth();
    Edit::save($this->clerk, $study)->assertSessionHasNoErrors();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $phone = '0599'.'000222';
    $study->person->update(['phone_primary' => $phone]);

    Edit::save($this->clerk, $study)
        ->assertSessionHas('status', __('case_studies.updated_letter', ['letter' => Edit::number($letter)]));

    expect(Edit::line($letter, $study)->phone)->toBe($phone);
});

it('asks for a new print when only the sender changed, without writing on the letter', function () {
    $study = paidOnTheFifth(state: ['sender_type' => 'other', 'sender_name' => 'جهة تجريبية']);
    Edit::save($this->clerk, $study)->assertSessionHasNoErrors();
    $letter = letterAt($this, '2026-12-05 09:20:00', $study);
    $row = Edit::row($letter);

    Edit::save($this->clerk, $study, data: ['sender_type' => 'other', 'sender_name' => 'جهة أخرى'])
        ->assertSessionHas('status', __('case_studies.updated_letter', ['letter' => Edit::number($letter)]));

    expect($study->fresh()->sender_name)->toBe('جهة أخرى')->and(Edit::row($letter))->toBe($row);
});
