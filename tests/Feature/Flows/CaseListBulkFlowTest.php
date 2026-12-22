<?php

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Corr::recipient();
});
afterEach(fn () => FakeViteManifest::remove());

it('walks the list: a letter across two governorates, a bigger page, then a bulk delete that returns to the list', function () {
    foreach (['case_studies.view', 'case_studies.delete', 'disbursements.revert', 'correspondences.view', 'correspondences.create'] as $name) {
        Permission::findOrCreate($name, 'web');
    }
    $user = User::factory()->create()->givePermissionTo(['case_studies.view', 'case_studies.delete', 'disbursements.revert', 'correspondences.view', 'correspondences.create']);
    $near = Corr::study(Governorate::factory()->create(), '120.00');
    $far = Corr::study(Governorate::factory()->create(), '80.00');
    $dollars = Corr::study(Governorate::factory()->create(), '10.00', Currency::Usd);

    $this->actingAs($user)->get(route('case-studies.index', ['per_page' => 200]))
        ->assertInertia(fn (Assert $page) => $page->where('studies.per_page', 200)->has('studies.data', 3));

    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => [$near->id, $far->id, $dollars->id]])
        ->assertSessionHasErrors('study_ids');
    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => [$near->id, $far->id], 'return' => 'back'])->assertRedirect();

    $letter = Correspondence::query()->sole();
    expect($letter->governorate_id)->toBeNull()->and($letter->studies_count)->toBe(2);

    $this->actingAs($user)->from(route('case-studies.index', ['per_page' => 200]))
        ->post(route('case-studies.bulk-destroy'), ['ids' => [$near->id, $dollars->id], 'reason' => 'سبب تجريبي'])
        ->assertSessionHasErrors('ids');
    expect(CaseStudy::query()->count())->toBe(3);

    $this->actingAs($user)->from(route('case-studies.index', ['per_page' => 200]))
        ->post(route('case-studies.bulk-destroy'), ['ids' => [$dollars->id], 'reason' => 'سبب تجريبي'])
        ->assertRedirect(route('case-studies.index', ['per_page' => 200]))
        ->assertSessionHas('status', __('case_studies.bulk_delete.done', ['count' => 1]));

    expect(CaseStudy::query()->count())->toBe(2)
        ->and(Activity::query()->where('event', 'deleted')->sole()->properties['reason'])->toBe('سبب تجريبي');
});
