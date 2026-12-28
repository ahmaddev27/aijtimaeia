<?php

use App\Enums\CaseStudyStatus;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks a group and an individual letter from the picker to the reprint with a full audit trail', function () {
    $governorate = Governorate::factory()->create();
    $user = Corr::user();
    $first = Corr::study($governorate, '120.00');
    $second = Corr::study($governorate, '80.00');
    $third = Corr::study($governorate, '50.00', state: ['case_description' => 'يعاني من مرض']);
    app(SettingsService::class)->update([SettingsService::RECIPIENT_NAME => 'مستلم تجريبي'], null);

    $this->actingAs($user)->get(route('correspondences.create'))->assertOk();
    $this->actingAs($user)->get(route('correspondences.create', ['governorate_id' => $governorate->id, 'currency' => 'ILS']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('correspondences/create')->has('candidates.data', 3));

    $response = $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => [$first->id, $second->id]]);
    $group = Correspondence::query()->sole();
    $response->assertRedirect(route('correspondences.edit', $group->id));
    expect($group->total_amount)->toBe('200.00');

    $this->actingAs($user)->get(route('correspondences.create', ['governorate_id' => $governorate->id, 'currency' => 'ILS']))
        ->assertInertia(fn ($page) => $page->has('candidates.data', 1)->where('candidates.data.0.id', $third->id));

    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$first->id]])->assertSessionHasErrors('study_ids');
    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$third->id]])->assertRedirect();
    expect(Correspondence::query()->count())->toBe(2)
        ->and(Correspondence::query()->latest('id')->first()->reason)->toBe('مرض');

    $this->actingAs($user)->get(route('correspondences.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('correspondences.data', 2));
    $pdf = $this->actingAs($user)->get(route('correspondences.pdf', $group->id))->assertOk();
    expect(substr($pdf->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(Activity::query()->where('log_name', 'export')->count())->toBe(1);
    $word = $this->actingAs($user)->get(route('correspondences.word', $group->id))->assertOk();
    expect(substr($word->streamedContent(), 0, 2))->toBe('PK')
        ->and(Activity::query()->where('log_name', 'export')->count())->toBe(2)
        ->and(Activity::query()->where('subject_type', $group->getMorphClass())->count())->toBeGreaterThanOrEqual(2);
});

it('walks a pending study from its page through the disbursement to its letter, with a separate audit entry for each step', function () {
    $governorate = Governorate::factory()->create();
    $user = Corr::user(['case_studies.view', 'correspondences.view', 'correspondences.create', 'disbursements.approve']);
    $study = Corr::study($governorate, state: ['status' => CaseStudyStatus::Pending, 'disbursed_at' => null]);
    $page = route('case-studies.show', $study);
    Corr::recipient();

    $this->actingAs($user)->get($page)->assertOk()
        ->assertInertia(fn ($inertia) => $inertia->where('correspondence.mode', 'disburse')->where('correspondence.disabled_reason', null));

    $this->actingAs($user)->from($page)->post(route('disbursements.approve', $study), ['amount' => '90.00', 'currency' => 'ILS', 'from' => 'study'])
        ->assertRedirect($page);
    expect($study->fresh()->status)->toBe(CaseStudyStatus::Disbursed)
        ->and(Correspondence::query()->count())->toBe(0);

    $this->actingAs($user)->get($page)->assertInertia(fn ($inertia) => $inertia->where('correspondence.mode', 'create'));

    $response = $this->actingAs($user)->from($page)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $letter = Correspondence::query()->sole();
    $response->assertRedirect(route('correspondences.edit', $letter->id));

    $this->actingAs($user)->get($page)
        ->assertInertia(fn ($inertia) => $inertia->missing('print')->where('correspondence.letter.id', $letter->id));
    expect(substr($this->actingAs($user)->get(route('correspondences.pdf', $letter->id))->assertOk()->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(Activity::query()->where('log_name', 'case_study')->count())->toBe(1)
        ->and(Activity::query()->where('subject_type', $letter->getMorphClass())->count())->toBeGreaterThanOrEqual(1);
});
