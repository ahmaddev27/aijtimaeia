<?php

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks a humanitarian case from decision to batch, print and export with a full audit trail', function () {
    $governorate = Governorate::factory()->create();
    $user = Ext::user(['external_cases.view', 'external_cases.review', 'external_cases.batch', 'external_cases.print', 'external_cases.export', 'external_cases.all_governorates']);
    $case = ExternalCase::factory()->create(['governorate_id' => $governorate->id, 'status' => ExternalCaseStatus::PendingGovernorate, 'batch_id' => null]);

    $this->actingAs($user)->post(route('external-cases.decision', $case), ['decision' => 'approved'])->assertRedirect();
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::GovernorateApproved);

    $this->actingAs($user)->get(route('external-case-batches.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('candidates.total', 0)->where('candidates.governorate_id', null));
    $this->actingAs($user)->get(route('external-case-batches.create', ['governorate_id' => $governorate->id]))->assertOk()
        ->assertInertia(fn ($page) => $page->has('candidates.data', 1)->where('candidates.data.0.id', $case->id));
    $this->actingAs($user)->post(route('external-case-batches.store'), ['governorate_id' => $governorate->id, 'case_ids' => [$case->id]])->assertRedirect();
    $batch = ExternalCaseBatch::query()->sole();
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch)->and($batch->governorate_id)->toBe($governorate->id);

    $this->actingAs($user)->get(route('external-case-batches.show', $batch))->assertOk();
    $pdf = $this->actingAs($user)->get(route('external-case-batches.pdf', $batch))->assertOk();
    expect(substr($pdf->streamedContent(), 0, 5))->toBe('%PDF-');
    $excel = $this->actingAs($user)->get(route('external-case-batches.excel', $batch))->assertOk();
    $excel->streamedContent();

    $this->actingAs($user)->post(route('external-cases.decision', $case), ['decision' => 'declined', 'note' => 'سبب'])->assertSessionHasErrors();

    expect(Activity::query()->where('log_name', 'export')->count())->toBe(2)
        ->and(Activity::query()->where('subject_type', $case->getMorphClass())->where('subject_id', $case->id)->count())->toBeGreaterThanOrEqual(2)
        ->and(Activity::query()->where('subject_type', $batch->getMorphClass())->where('subject_id', $batch->id)->exists())->toBeTrue();
});
