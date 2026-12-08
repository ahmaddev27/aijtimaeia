<?php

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
    app(SettingsService::class)->update([SettingsService::RECIPIENT_NAME => 'مستلم تجريبي'], null);

    $this->actingAs($user)->get(route('correspondences.create'))->assertOk();
    $this->actingAs($user)->get(route('correspondences.create', ['governorate_id' => $governorate->id, 'currency' => 'ILS']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('correspondences/create')->has('candidates.data', 2));

    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => [$first->id, $second->id]])
        ->assertRedirect(route('correspondences.index'));
    $group = Correspondence::query()->sole();
    expect($group->total_amount)->toBe('200.00');

    $this->actingAs($user)->get(route('correspondences.create', ['governorate_id' => $governorate->id, 'currency' => 'ILS']))
        ->assertInertia(fn ($page) => $page->where('candidates.data.0.earlier_numbers', fn ($numbers) => count($numbers) === 1));

    $this->actingAs($user)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$first->id], 'reason' => 'سبب تجريبي'])->assertRedirect();
    expect(Correspondence::query()->count())->toBe(2);

    $this->actingAs($user)->get(route('correspondences.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('correspondences.data', 2));
    $pdf = $this->actingAs($user)->get(route('correspondences.pdf', $group->id))->assertOk();
    expect(substr($pdf->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(Activity::query()->where('log_name', 'export')->count())->toBe(1)
        ->and(Activity::query()->where('subject_type', $group->getMorphClass())->count())->toBeGreaterThanOrEqual(2);
});
