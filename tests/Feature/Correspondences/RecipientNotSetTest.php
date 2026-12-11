<?php

use App\Enums\CaseStudyStatus;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\User;
use App\Services\Correspondences\CorrespondenceService;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function viewer(): User
{
    return Corr::user(['case_studies.view', 'correspondences.view', 'correspondences.create']);
}

/** Stores the recipient as the settings page would: empty, or the config default. */
function storeRecipient(string $name): void
{
    app(SettingsService::class)->update([SettingsService::RECIPIENT_NAME => $name], null);
}

it('reports the recipient as not set while it is empty or still the default, on every page with the buttons', function (string $stored) {
    storeRecipient($stored === 'default' ? (string) config('letter.recipient_name') : '');
    $study = Corr::study(Governorate::factory()->create());
    $this->actingAs(viewer());

    $this->get(route('case-studies.show', $study))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('correspondence.recipient_set', false));
    $this->get(route('case-studies.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('recipient_set', false));
    $this->get(route('correspondences.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('recipient_set', false));
    $this->get(route('correspondences.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('recipient_set', false)->where('min_group', CorrespondenceService::MIN_GROUP_STUDIES));
})->with(['the config default' => ['default'], 'empty' => ['empty']]);

it('reports the recipient as set once a real one is saved, with the same rule the service refuses by', function () {
    Corr::recipient();
    $study = Corr::study(Governorate::factory()->create());
    $this->actingAs(viewer());

    $this->get(route('case-studies.show', $study))
        ->assertInertia(fn (Assert $page) => $page->where('correspondence.recipient_set', true));
    $this->get(route('case-studies.index'))
        ->assertInertia(fn (Assert $page) => $page->where('recipient_set', true));
    $this->get(route('correspondences.index'))
        ->assertInertia(fn (Assert $page) => $page->where('recipient_set', true));
    $this->get(route('correspondences.create'))
        ->assertInertia(fn (Assert $page) => $page->where('recipient_set', true));

    expect(app(CorrespondenceService::class)->isRecipientSet())->toBeTrue();
});

it('also flags a pending study page, where the button disburses first', function () {
    $study = Corr::study(Governorate::factory()->create(), state: ['status' => CaseStudyStatus::Pending, 'disbursed_at' => null]);
    $this->actingAs(viewer());

    $this->get(route('case-studies.show', $study))
        ->assertInertia(fn (Assert $page) => $page->where('correspondence.recipient_set', false));
});

it('still refuses every letter while the recipient is not set', function () {
    $study = Corr::study(Governorate::factory()->create());

    $this->actingAs(viewer())
        ->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id], 'reason' => 'سبب تجريبي'])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.recipient_unset')]);

    expect(Correspondence::query()->count())->toBe(0);
});

it('still refuses a group of one study', function () {
    Corr::recipient();
    $study = Corr::study(Governorate::factory()->create());

    $this->actingAs(viewer())
        ->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => [$study->id]])
        ->assertSessionHasErrors(['study_ids' => __('correspondences.errors.group_min')]);
});

it('marks the recipient as not set on the letter settings page, and as set after a real one is saved', function () {
    Permission::findOrCreate('settings.manage', 'web');
    $manager = User::factory()->create()->givePermissionTo('settings.manage');
    $this->actingAs($manager);

    $this->get(route('admin.letter-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('recipient_set', false)->where('settings.recipient_name', config('letter.recipient_name')));

    Corr::recipient();

    $this->get(route('admin.letter-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('recipient_set', true));
});
