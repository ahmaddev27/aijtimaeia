<?php

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->own = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id]);
    $this->foreign = ExternalCase::factory()->create(['governorate_id' => $this->north->id]);
});

afterEach(fn () => FakeViteManifest::remove());

function showEditBatchedCase(Governorate $governorate): ExternalCase
{
    return ExternalCase::factory()->status(ExternalCaseStatus::InBatch)->create([
        'governorate_id' => $governorate->id, 'batch_id' => ExternalCaseBatch::factory()->create(['governorate_id' => $governorate->id])->id,
    ]);
}

function externalCaseEditBody(): array
{
    return [
        'family_size' => 8, 'housing_type' => 'owned', 'case_description' => 'وصف معدل', 'amount' => '200', 'currency' => 'ILS',
    ];
}

it('shows an own request with its actions', function () {
    $this->actingAs(Ext::clerk($this->alpha))->get(route('external-cases.show', $this->own))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('external-cases/show')
            ->where('case.id', $this->own->id)
            ->where('case.status.label', ExternalCaseStatus::GovernorateApproved->label())
            ->where('can.update', true)->where('can.delete', true)->where('can.print', true));
});

it('denies another governorate on show, edit, update, delete and letter', function () {
    $clerk = Ext::clerk($this->alpha);

    $this->actingAs($clerk);
    $this->get(route('external-cases.show', $this->foreign))->assertForbidden();
    $this->get(route('external-cases.edit', $this->foreign))->assertForbidden();
    $this->put(route('external-cases.update', $this->foreign), externalCaseEditBody())->assertForbidden();
    $this->delete(route('external-cases.destroy', $this->foreign))->assertForbidden();
    $this->get(route('external-cases.letter', $this->foreign))->assertForbidden();

    expect($this->foreign->fresh()->family_size)->toBe(5)->and($this->foreign->fresh()->trashed())->toBeFalse();
});

it('denies a user with no governorate everything about a request', function () {
    $this->actingAs(Ext::clerk(null))->get(route('external-cases.show', $this->own))->assertForbidden();
});

it('lets a holder of all_governorates open any governorate', function () {
    $user = Ext::user(['external_cases.view', 'external_cases.all_governorates']);

    $this->actingAs($user)->get(route('external-cases.show', $this->foreign))->assertOk();
});

it('answers 404 for an unknown request', function () {
    $this->actingAs(Ext::clerk($this->alpha))->get(route('external-cases.show', 999999))->assertNotFound();
});

it('edits an approved case that is in no batch, rebuilds the snapshot and audits the change', function () {
    $this->actingAs(Ext::clerk($this->alpha))->put(route('external-cases.update', $this->own), externalCaseEditBody())
        ->assertRedirect(route('external-cases.show', $this->own->id));

    $case = $this->own->fresh();
    expect($case->family_size)->toBe(8)->and($case->case_description)->toBe('وصف معدل')
        ->and($case->person_snapshot['full_name'])->toBe($case->person->full_name);
    $row = Activity::query()->where('log_name', 'external_case')->where('event', 'updated')->firstOrFail();
    expect($row->subject_id)->toBe($this->own->id);
});

it('writes no audit entry for an edit that changes nothing', function () {
    $clerk = Ext::clerk($this->alpha);
    $this->actingAs($clerk)->put(route('external-cases.update', $this->own), externalCaseEditBody())->assertRedirect();
    $count = Activity::query()->where('log_name', 'external_case')->where('event', 'updated')->count();

    $this->actingAs($clerk)->put(route('external-cases.update', $this->own), externalCaseEditBody())->assertRedirect();

    expect($count)->toBe(1)
        ->and(Activity::query()->where('log_name', 'external_case')->where('event', 'updated')->count())->toBe(1);
});

it('denies the edit once the case is in a batch', function () {
    $case = showEditBatchedCase($this->alpha);
    $this->actingAs(Ext::clerk($this->alpha));

    $this->get(route('external-cases.edit', $case))->assertForbidden();
    $this->put(route('external-cases.update', $case), externalCaseEditBody())->assertForbidden();

    expect($case->fresh()->family_size)->toBe(5);
});

it('refuses the super admin an edit of a case that is in a batch, and lets them delete it', function () {
    $case = showEditBatchedCase($this->alpha);
    $this->actingAs(AuthorizationHelpers::superAdmin());

    $this->put(route('external-cases.update', $case), externalCaseEditBody())->assertSessionHasErrors('status');
    expect($case->fresh()->family_size)->toBe(5);

    $this->delete(route('external-cases.destroy', $case))->assertSessionHasNoErrors();

    expect($case->fresh()->trashed())->toBeTrue();
});

it('soft-deletes a case that is in no batch and audits it', function () {
    $this->actingAs(Ext::clerk($this->alpha))->delete(route('external-cases.destroy', $this->own))
        ->assertRedirect(route('external-cases.index'));

    expect(ExternalCase::query()->find($this->own->id))->toBeNull()
        ->and(ExternalCase::withTrashed()->find($this->own->id))->not->toBeNull()
        ->and(Activity::query()->where('log_name', 'external_case')->where('event', 'deleted')->count())->toBe(1);
});

it('requires the matching permission for edit and delete', function () {
    $viewer = Ext::user(['external_cases.view'], $this->alpha);

    $this->actingAs($viewer);
    $this->get(route('external-cases.edit', $this->own))->assertForbidden();
    $this->delete(route('external-cases.destroy', $this->own))->assertForbidden();
});
