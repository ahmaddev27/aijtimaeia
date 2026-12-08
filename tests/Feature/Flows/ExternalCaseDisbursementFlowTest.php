<?php

use App\Enums\AuditLogName;
use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\Governorate;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks a humanitarian case from entry and the governorate decision, through a batch, to the committee disbursement and its revert', function () {
    $governorate = Governorate::factory()->create();
    $clerk = Ext::user(['external_cases.view', 'external_cases.create', 'external_cases.review', 'external_cases.batch'], $governorate);
    $committee = Ext::user(['disbursements.view', 'disbursements.approve', 'disbursements.reject', 'disbursements.revert'], $governorate);

    $this->actingAs($clerk)->post(route('external-cases.store'), Ext::payload($governorate))->assertSessionHasNoErrors();
    $case = ExternalCase::query()->sole();
    $number = $case->outgoing_number.'/'.$case->outgoing_year;

    // Not in a batch yet: the screen finds it but offers no action, and the server refuses a direct call.
    $this->actingAs($committee)->get(route('disbursements.index', ['section' => 'external', 'number' => $number]))
        ->assertInertia(fn (Assert $page) => $page->where('card.id', $case->id)->where('card.actions.approve', false));
    $this->postJson(route('external-disbursements.approve', $case))->assertUnprocessable();

    $this->actingAs($clerk)->post(route('external-cases.decision', $case), ['decision' => 'approved'])->assertSessionHasNoErrors();
    $this->post(route('external-case-batches.store'), ['case_ids' => [$case->id]])->assertSessionHasNoErrors();
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch);

    $before = DataVersion::current();
    $this->actingAs($committee)->get(route('disbursements.index', ['section' => 'external', 'number' => $number]))
        ->assertInertia(fn (Assert $page) => $page->where('card.actions', ['approve' => true, 'reject' => true, 'revert' => false]));
    $this->post(route('external-disbursements.approve', $case))->assertRedirect(route('external-disbursements.show', $case));

    $fresh = $case->fresh();
    expect($fresh->status)->toBe(ExternalCaseStatus::Disbursed)->and($fresh->disbursed_by)->toBe($committee->id)
        ->and(DataVersion::current())->toBeGreaterThan($before);

    $this->get(route('external-disbursements.show', $case))->assertInertia(fn (Assert $page) => $page
        ->where('card.status.value', 'disbursed')->where('card.actions', ['approve' => false, 'reject' => false, 'revert' => true]));
    $this->post(route('external-disbursements.revert', $case), ['reason' => 'تصحيح خطأ'])->assertRedirect();
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch)->and($case->fresh()->disbursed_at)->toBeNull();

    $events = Activity::query()->where('log_name', AuditLogName::ExternalCase->value)->where('event', 'status_changed')->orderBy('id')->get();
    expect($events->map(fn (Activity $row): string => $row->attribute_changes['attributes']['status'])->all())
        ->toBe(['governorate_approved', 'in_batch', 'disbursed', 'in_batch']);
});
