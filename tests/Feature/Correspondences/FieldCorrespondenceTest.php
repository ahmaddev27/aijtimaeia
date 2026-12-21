<?php

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Corr::recipient();
});
afterEach(fn () => FakeViteManifest::remove());

/** The study page's viewer: may open studies and make letters; the rest is added per test. */
function fieldUser(string ...$extra)
{
    return Corr::user(['case_studies.view', 'correspondences.create', ...$extra]);
}

it('refuses an individual letter and a group for a study that is not disbursed', function () {
    $governorate = Governorate::factory()->create();
    $pending = Corr::study($governorate, state: ['status' => CaseStudyStatus::Pending, 'disbursed_at' => null]);
    $paid = Corr::study($governorate);
    $user = Corr::user();

    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$pending->id]])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.unavailable')]);
    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => [$pending->id, $paid->id]])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.unavailable')]);

    expect(Correspondence::query()->count())->toBe(0);
});

it('lands back on the page that asked, with the print flash', function () {
    $study = Corr::study(Governorate::factory()->create());
    $page = route('case-studies.show', $study);

    $this->actingAs(Corr::user())->from($page)
        ->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id], 'return' => 'back'])
        ->assertRedirect($page)
        ->assertSessionHas('print', Correspondence::query()->sole()->id);
});

it('ignores a foreign or unrelated Referer and uses the letters list instead', function (string $referer) {
    $study = Corr::study(Governorate::factory()->create());

    $this->actingAs(Corr::user())->from($referer)
        ->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id], 'return' => 'back'])
        ->assertRedirect(route('correspondences.index'));
})->with([
    'another host' => ['https://evil.test/x'],
    'another host with a study-like path' => ['https://evil.test/case-studies/1'],
    'same host, another page' => ['http://localhost/persons'],
]);

it('keeps a same-host case-studies list address, with its filters', function () {
    $study = Corr::study(Governorate::factory()->create());
    $page = route('case-studies.index', ['page' => 2]);

    $this->actingAs(Corr::user())->from($page)
        ->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id], 'return' => 'back'])
        ->assertRedirect($page);
});

it('refuses an unknown return value', function () {
    $study = Corr::study(Governorate::factory()->create());

    $this->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id], 'return' => 'https://example.test'])
        ->assertSessionHasErrors('return');
});

it('gives a disbursed row its current letter, and the governorate id, for a user who may make letters', function () {
    $governorate = Governorate::factory()->create();
    $study = Corr::study($governorate);
    $this->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $letter = Correspondence::query()->sole();

    $this->actingAs(fieldUser())->get(route('case-studies.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.correspond', true)
            ->where('studies.data.0.governorate_id', $governorate->id)
            ->where('studies.data.0.correspondence', ['id' => $letter->id, 'number' => $letter->outgoing_number.'/'.$letter->outgoing_year]));
});

it('sends no letter numbers and no selection to a user who may not make letters', function () {
    Corr::study(Governorate::factory()->create());

    $this->actingAs(Corr::user(['case_studies.view']))->get(route('case-studies.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.correspond', false)->missing('studies.data.0.correspondence'));
});

it('shows the button as a direct letter for a disbursed study, with its letter to print', function () {
    $study = Corr::study(Governorate::factory()->create());
    $user = fieldUser('correspondences.view');
    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $letter = Correspondence::query()->sole();

    $this->actingAs($user)->get(route('case-studies.show', $study))->assertOk()
        ->assertInertia(fn ($page) => $page->where('correspondence.mode', 'create')
            ->where('correspondence.disabled_reason', null)
            ->where('correspondence.disbursement', null)
            ->where('correspondence.letter', ['id' => $letter->id, 'number' => $letter->outgoing_number.'/'.$letter->outgoing_year])
            ->where('correspondence.letter_viewable', true));
});

it('shows the button as disburse-first for a pending study, with the dialog data for an approver', function () {
    $study = CaseStudy::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);

    $this->actingAs(fieldUser('disbursements.approve'))->get(route('case-studies.show', $study))->assertOk()
        ->assertInertia(fn ($page) => $page->where('correspondence.mode', 'disburse')
            ->where('correspondence.disabled_reason', null)
            ->has('correspondence.disbursement.currencies', 2)
            ->has('correspondence.disbursement.budget'));
});

it('disables the button, with the reason, for a pending study when the user may not disburse', function () {
    $study = CaseStudy::factory()->create();

    $this->actingAs(fieldUser())->get(route('case-studies.show', $study))->assertOk()
        ->assertInertia(fn ($page) => $page->where('correspondence.mode', 'disburse')
            ->where('correspondence.disabled_reason', __('correspondences.needs_approval'))
            ->where('correspondence.disbursement', null));
});

it('shows no button for a rejected study or for a user who may not make letters', function () {
    $rejected = CaseStudy::factory()->rejected()->create();
    $paid = Corr::study(Governorate::factory()->create());

    $this->actingAs(fieldUser())->get(route('case-studies.show', $rejected))->assertInertia(fn ($page) => $page->where('correspondence', null));
    $this->actingAs(Corr::user(['case_studies.view']))->get(route('case-studies.show', $paid))->assertInertia(fn ($page) => $page->where('correspondence', null));
});

it('keeps the study page after an approval that came from it, and the approval screen otherwise', function () {
    $user = Corr::user(['disbursements.approve', 'case_studies.view']);
    $body = ['amount' => '120.00', 'currency' => 'ILS'];
    $fromPage = CaseStudy::factory()->create();
    $fromScreen = CaseStudy::factory()->create();

    $this->actingAs($user)->post(route('disbursements.approve', $fromPage), $body + ['from' => 'study'])
        ->assertRedirect(route('case-studies.show', $fromPage));
    $this->actingAs($user)->post(route('disbursements.approve', $fromScreen), $body)
        ->assertRedirect(route('disbursements.show', $fromScreen));
    $this->actingAs($user)->post(route('disbursements.approve', CaseStudy::factory()->create()), $body + ['from' => 'elsewhere'])
        ->assertSessionHasErrors('from');

    expect($fromPage->fresh()->status)->toBe(CaseStudyStatus::Disbursed);
});

it('lands on the disbursement screen, not a 403, when the approver may not open studies', function () {
    $user = Corr::user(['disbursements.approve', 'disbursements.view']);
    $study = CaseStudy::factory()->create();

    $this->actingAs($user)->post(route('disbursements.approve', $study), ['amount' => '120.00', 'currency' => 'ILS', 'from' => 'study'])
        ->assertRedirect(route('disbursements.show', $study));

    expect($study->fresh()->status)->toBe(CaseStudyStatus::Disbursed);
});

it('still opens and prints a letter whose study was later set back to pending', function () {
    $study = Corr::study(Governorate::factory()->create());
    $user = fieldUser('correspondences.view');
    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $letter = Correspondence::query()->sole();
    $study->forceFill(['status' => CaseStudyStatus::Pending, 'disbursed_at' => null])->save();

    $this->actingAs($user)->get(route('case-studies.show', $study))->assertOk();
    $response = $this->actingAs($user)->get(route('correspondences.pdf', $letter->id))->assertOk();

    expect(substr($response->streamedContent(), 0, 5))->toBe('%PDF-');
});

it('keeps an internal case-study path and an uppercase variant of this host', function (string $referer, string $expected) {
    $study = Corr::study(Governorate::factory()->create());

    $this->actingAs(Corr::user())->from($referer)
        ->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id], 'return' => 'back'])
        ->assertRedirect(url($expected));
})->with([
    'internal path' => ['/case-studies/12', '/case-studies/12'],
    'uppercase host' => ['http://LOCALHOST/case-studies/12?x=1', '/case-studies/12?x=1'],
]);

it('refuses the same host on another port or scheme', function (string $referer) {
    $study = Corr::study(Governorate::factory()->create());

    $this->actingAs(Corr::user())->from($referer)
        ->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id], 'return' => 'back'])
        ->assertRedirect(route('correspondences.index'));
})->with([
    'other port' => ['http://localhost:8080/case-studies/12'],
    'other scheme' => ['https://localhost/case-studies/12'],
]);

it('tells the list what each row can do about a letter, and who may print and disburse', function () {
    $paid = Corr::study(Governorate::factory()->create());
    $pending = CaseStudy::factory()->create();
    $rejected = CaseStudy::factory()->rejected()->create();

    $modes = fn ($user) => collect($this->actingAs($user)->get(route('case-studies.index'))->assertOk()
        ->viewData('page')['props']['studies']['data'])->pluck('send_mode', 'id');

    $with = $modes(fieldUser('case_studies.print', 'disbursements.approve'));

    expect($with[$paid->id])->toBe('create')
        ->and($with[$pending->id])->toBe('disburse')
        ->and($with[$rejected->id])->toBeNull();

    $this->actingAs(fieldUser('case_studies.print', 'disbursements.approve'))->get(route('case-studies.index'))
        ->assertInertia(fn ($page) => $page->where('can.print', true)->where('can.disburse', true)->where('can.update', false)->where('can.delete', false)
            ->where('send_notes.not_pending_update', __('case_studies.errors.not_pending_update'))
            ->where('send_notes.delete_needs_revert', __('case_studies.errors.delete_needs_revert'))
            ->where('send_notes.needs_approval', __('correspondences.needs_approval'))
            ->where('send_notes.not_eligible', __('correspondences.not_eligible')));
});

it('gives no print or disburse right to a list viewer without them', function () {
    Corr::study(Governorate::factory()->create());

    $this->actingAs(fieldUser())->get(route('case-studies.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.print', false)->where('can.disburse', false));
    $this->actingAs(Corr::user(['case_studies.view']))->get(route('case-studies.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.correspond', false)->missing('studies.data.0.send_mode'));
});

it('opens the disbursement dialog from ?send=1 only while the button is enabled', function () {
    $study = CaseStudy::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);
    $paid = Corr::study(Governorate::factory()->create());
    $open = fn ($user, $target, $query = ['send' => 1]) => $this->actingAs($user)
        ->get(route('case-studies.show', $target->id).'?'.http_build_query($query))->assertOk()
        ->viewData('page')['props']['correspondence']['open'];

    expect($open(fieldUser('disbursements.approve'), $study))->toBeTrue()
        ->and($open(fieldUser('disbursements.approve'), $study, []))->toBeFalse()
        ->and($open(fieldUser('disbursements.approve'), $study, ['send' => 'x']))->toBeFalse()
        ->and($open(fieldUser(), $study))->toBeFalse()
        ->and($open(fieldUser('disbursements.approve'), $paid))->toBeFalse();
});

it('keeps the dialog shut for ?send=1 while the recipient is not set', function () {
    $study = CaseStudy::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);
    app(SettingsService::class)->update([SettingsService::RECIPIENT_NAME => ''], null);

    $this->actingAs(fieldUser('disbursements.approve'))->get(route('case-studies.show', $study->id).'?send=1')->assertOk()
        ->assertInertia(fn ($page) => $page->where('correspondence.open', false));
});

it('tells the list who may edit and delete a study', function () {
    Corr::study(Governorate::factory()->create());

    $this->actingAs(fieldUser('case_studies.update', 'case_studies.delete'))->get(route('case-studies.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.update', true)->where('can.delete', true));
    $this->actingAs(fieldUser('case_studies.update'))->get(route('case-studies.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.update', true)->where('can.delete', false));
});

it('marks the letter as not printable for a creator who may not view letters', function () {
    $study = Corr::study(Governorate::factory()->create());
    $this->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]]);

    $this->actingAs(fieldUser())->get(route('case-studies.show', $study))
        ->assertInertia(fn ($page) => $page->where('correspondence.letter.id', Correspondence::query()->sole()->id)->where('correspondence.letter_viewable', false));
    $this->actingAs(fieldUser())->get(route('case-studies.index'))
        ->assertInertia(fn ($page) => $page->where('can.view_letters', false)->has('studies.data.0.correspondence.number'));
});

it('does not count a letter from before a repeated disbursement, on the list or the study page', function () {
    $study = Corr::study(Governorate::factory()->create());
    $this->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $study->update(['disbursed_at' => now()->addMinute()]);

    $this->actingAs(fieldUser('correspondences.view'))->get(route('case-studies.index'))
        ->assertInertia(fn ($page) => $page->where('studies.data.0.correspondence', null));
    $this->actingAs(fieldUser('correspondences.view'))->get(route('case-studies.show', $study))
        ->assertInertia(fn ($page) => $page->where('correspondence.letter', null));
});

it('leaves a study with a letter out of the group candidates', function () {
    $governorate = Governorate::factory()->create();
    $lettered = Corr::study($governorate);
    $free = Corr::study($governorate);
    $this->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$lettered->id]]);

    $this->actingAs(Corr::user())->get(route('correspondences.create', ['governorate_id' => $governorate->id, 'currency' => 'ILS']))
        ->assertInertia(fn ($page) => $page->has('candidates.data', 1)->where('candidates.data.0.id', $free->id));
});
