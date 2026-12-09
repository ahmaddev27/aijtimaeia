<?php

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Services\ExternalCases\ExternalCaseDecisionService;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->case = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id]);
    $this->reviewer = Ext::user(['external_cases.view', 'external_cases.review'], $this->alpha);
});

afterEach(fn () => FakeViteManifest::remove());

it('approves a pending request and clears any reason', function () {
    $this->actingAs($this->reviewer)->post(route('external-cases.decision', $this->case), ['decision' => 'approved'])
        ->assertRedirect(route('external-cases.show', $this->case));

    $case = $this->case->fresh();
    expect($case->status)->toBe(ExternalCaseStatus::GovernorateApproved)
        ->and($case->reviewed_by)->toBe($this->reviewer->id)
        ->and($case->reviewed_at)->not->toBeNull()
        ->and($case->review_note)->toBeNull();
});

it('declines with a mandatory reason in Arabic', function () {
    $this->actingAs($this->reviewer)->post(route('external-cases.decision', $this->case), ['decision' => 'declined'])
        ->assertSessionHasErrors(['note' => 'سبب عدم الاعتماد إجباري.']);
    $this->actingAs($this->reviewer)->post(route('external-cases.decision', $this->case), ['decision' => 'declined', 'note' => '   '])
        ->assertSessionHasErrors('note');
    expect($this->case->fresh()->status)->toBe(ExternalCaseStatus::PendingGovernorate);

    $this->actingAs($this->reviewer)->post(route('external-cases.decision', $this->case), ['decision' => 'declined', 'note' => 'سبب تجريبي'])
        ->assertSessionHasNoErrors();
    expect($this->case->fresh())->status->toBe(ExternalCaseStatus::GovernorateDeclined)->review_note->toBe('سبب تجريبي');
});

it('lets the governorate change its decision both ways while the request is in no batch', function () {
    $post = fn (array $body) => $this->actingAs($this->reviewer)->post(route('external-cases.decision', $this->case), $body);

    $post(['decision' => 'approved']);
    $post(['decision' => 'declined', 'note' => 'تراجع']);
    expect($this->case->fresh()->status)->toBe(ExternalCaseStatus::GovernorateDeclined);

    $post(['decision' => 'approved']);
    expect($this->case->fresh())->status->toBe(ExternalCaseStatus::GovernorateApproved)->review_note->toBeNull();
});

it('refuses the same decision twice and an unknown decision', function () {
    $post = fn (array $body) => $this->actingAs($this->reviewer)->post(route('external-cases.decision', $this->case), $body);

    $post(['decision' => 'approved']);
    $post(['decision' => 'approved'])->assertSessionHasErrors(['decision' => __('external_cases.decision.not_allowed')]);
    $post(['decision' => 'disbursed'])->assertSessionHasErrors('decision');
});

it('locks the decision once the request is in a batch, on the locked row inside the service', function () {
    $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $this->alpha->id]);
    $case = ExternalCase::factory()->governorateApproved()->create(['governorate_id' => $this->alpha->id, 'status' => ExternalCaseStatus::InBatch, 'batch_id' => $batch->id]);

    $this->actingAs($this->reviewer)->post(route('external-cases.decision', $case), ['decision' => 'declined', 'note' => 'x'])
        ->assertSessionHasErrors(['decision' => __('external_cases.decision.locked')]);

    // The super admin skips the policy: the service alone must refuse, also when the status column lags the batch id.
    $stale = ExternalCase::factory()->governorateApproved()->create(['governorate_id' => $this->alpha->id, 'batch_id' => $batch->id]);
    expect(fn () => app(ExternalCaseDecisionService::class)->decide($stale->id, ExternalCaseStatus::GovernorateDeclined, 'x', $this->reviewer))
        ->toThrow(ValidationException::class);
    expect($stale->fresh()->status)->toBe(ExternalCaseStatus::GovernorateApproved);
});

it('writes the audit row in the same transaction and bumps the data version after commit', function () {
    $before = DataVersion::current();

    $this->actingAs($this->reviewer)->post(route('external-cases.decision', $this->case), ['decision' => 'declined', 'note' => 'سبب تجريبي']);

    $row = Activity::query()->where('subject_type', ExternalCase::class)->where('event', 'status_changed')->sole();
    expect($row->attribute_changes['old']['status'])->toBe('pending_governorate')
        ->and($row->attribute_changes['attributes']['status'])->toBe('governorate_declined')
        ->and($row->properties['reason'])->toBe('سبب تجريبي')
        ->and(DataVersion::current())->toBeGreaterThan($before);
});

it('writes no audit row and no version bump when the decision is refused', function () {
    $before = DataVersion::current();

    $this->actingAs($this->reviewer)->post(route('external-cases.decision', $this->case), ['decision' => 'declined']);

    expect(Activity::query()->where('event', 'status_changed')->count())->toBe(0)->and(DataVersion::current())->toBe($before);
});

it('refuses a user without the review permission and another governorate by direct url', function () {
    $this->actingAs(Ext::user(['external_cases.view'], $this->alpha))->post(route('external-cases.decision', $this->case), ['decision' => 'approved'])->assertForbidden();
    $this->actingAs(Ext::user(['external_cases.view', 'external_cases.review'], $this->north))->post(route('external-cases.decision', $this->case), ['decision' => 'approved'])->assertForbidden();
    $this->actingAs(Ext::user(['external_cases.view', 'external_cases.review']))->post(route('external-cases.decision', $this->case), ['decision' => 'approved'])->assertForbidden();

    expect($this->case->fresh()->status)->toBe(ExternalCaseStatus::PendingGovernorate);
});

it('lets a user with all governorates decide anywhere', function () {
    $everything = Ext::user(['external_cases.view', 'external_cases.review', 'external_cases.all_governorates']);

    $this->actingAs($everything)->post(route('external-cases.decision', $this->case), ['decision' => 'approved'])->assertRedirect();

    expect($this->case->fresh()->status)->toBe(ExternalCaseStatus::GovernorateApproved);
});

it('offers the decision controls only while the request is open to the governorate', function () {
    $this->actingAs($this->reviewer)->get(route('external-cases.show', $this->case))->assertInertia(fn ($page) => $page->where('can.review', true));

    $inBatch = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id, 'status' => ExternalCaseStatus::InBatch]);
    $this->actingAs($this->reviewer)->get(route('external-cases.show', $inBatch))->assertInertia(fn ($page) => $page->where('can.review', false));

    $viewer = Ext::user(['external_cases.view'], $this->alpha);
    $this->actingAs($viewer)->get(route('external-cases.show', $this->case))->assertInertia(fn ($page) => $page->where('can.review', false));
});
