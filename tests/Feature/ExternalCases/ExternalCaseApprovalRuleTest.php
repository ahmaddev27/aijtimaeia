<?php

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Services\ExternalCases\ExternalCaseBatchService;
use App\Services\ExternalCases\ExternalCaseService;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->alpha = Governorate::factory()->create();
    $this->clerk = Ext::user(['external_cases.view', 'external_cases.create', 'external_cases.update', 'external_cases.delete', 'external_cases.batch'], $this->alpha);
});

afterEach(fn () => FakeViteManifest::remove());

function approvalRuleBatched(Governorate $governorate): ExternalCase
{
    return ExternalCase::factory()->status(ExternalCaseStatus::InBatch)->create([
        'governorate_id' => $governorate->id, 'batch_id' => ExternalCaseBatch::factory()->create(['governorate_id' => $governorate->id])->id,
    ]);
}

it('creates a case approved and offers it to a batch at once', function () {
    $this->actingAs($this->clerk)->post(route('external-cases.store'), Ext::payload($this->alpha))->assertSessionHasNoErrors();
    $case = ExternalCase::query()->sole();

    expect($case->status)->toBe(ExternalCaseStatus::GovernorateApproved)->and($case->reviewed_at)->toBeNull();
    $this->get(route('external-case-batches.create'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('candidates.data', 1)->where('candidates.data.0.id', $case->id));
    $this->post(route('external-case-batches.store'), ['case_ids' => [$case->id]])->assertSessionHasNoErrors();

    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch);
});

it('answers 404 on the old decision route', function () {
    $case = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id]);

    $this->actingAs($this->clerk)->post('/external-cases/'.$case->id.'/decision', ['decision' => 'declined', 'note' => 'x'])->assertNotFound();

    expect($case->fresh()->status)->toBe(ExternalCaseStatus::GovernorateApproved);
});

it('edits and deletes a case that is in no batch, with an audit row each', function () {
    $case = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id]);
    $before = DataVersion::current();

    $this->actingAs($this->clerk)->put(route('external-cases.update', $case), ['family_size' => 9, 'housing_type' => 'owned', 'case_description' => 'وصف جديد', 'amount' => '10', 'currency' => 'USD'])
        ->assertSessionHasNoErrors();
    $this->delete(route('external-cases.destroy', $case))->assertRedirect(route('external-cases.index'));

    expect(ExternalCase::query()->find($case->id))->toBeNull()
        ->and(Activity::query()->where('log_name', 'external_case')->whereIn('event', ['updated', 'deleted'])->count())->toBe(2)
        ->and(DataVersion::current())->toBeGreaterThan($before);
});

it('refuses an edit and a delete once the case is in a batch, with the new Arabic message', function () {
    $case = approvalRuleBatched($this->alpha);
    $this->actingAs(AuthorizationHelpers::superAdmin());

    $this->put(route('external-cases.update', $case), ['family_size' => 9, 'housing_type' => 'owned', 'case_description' => 'x', 'amount' => '10', 'currency' => 'USD'])
        ->assertSessionHasErrors(['status' => __('external_cases.errors.in_batch_update')]);
    $this->delete(route('external-cases.destroy', $case))->assertSessionHasErrors(['status' => __('external_cases.errors.in_batch_delete')]);

    expect(__('external_cases.errors.in_batch_delete'))->toContain('بعد دخوله كشفاً')
        ->and($case->fresh()->trashed())->toBeFalse()->and($case->fresh()->family_size)->toBe(5);
});

it('refuses an approved row that already holds a batch id, on the locked row', function () {
    $case = ExternalCase::factory()->create([
        'governorate_id' => $this->alpha->id, 'batch_id' => ExternalCaseBatch::factory()->create(['governorate_id' => $this->alpha->id])->id,
    ]);

    expect(fn () => app(ExternalCaseService::class)->delete($case->id))->toThrow(ValidationException::class);
    expect($case->fresh()->trashed())->toBeFalse();
});

it('locks the row with FOR UPDATE before it checks an edit or a delete', function () {
    $case = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id]);
    DB::enableQueryLog();

    app(ExternalCaseService::class)->delete($case->id);

    expect(collect(array_column(DB::getQueryLog(), 'query'))->contains(fn (string $q) => str_contains($q, 'from `external_cases`') && str_contains($q, 'for update')))->toBeTrue();
});

it('loses cleanly when the case is deleted before the batch takes it', function () {
    $case = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id]);
    app(ExternalCaseService::class)->delete($case->id);

    expect(fn () => app(ExternalCaseBatchService::class)->create([$case->id], $this->clerk))->toThrow(ValidationException::class);
    expect(ExternalCaseBatch::query()->count())->toBe(0);
});

it('loses cleanly when the batch took the case before an edit or a delete', function () {
    $case = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id]);
    app(ExternalCaseBatchService::class)->create([$case->id], $this->clerk);

    expect(fn () => app(ExternalCaseService::class)->update($case->id, ['family_size' => 9], $this->clerk))->toThrow(ValidationException::class);
    expect(fn () => app(ExternalCaseService::class)->delete($case->id))->toThrow(ValidationException::class);
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch)->and($case->fresh()->trashed())->toBeFalse();
});

it('gives the validation answer, not a 500, to a bookmark with the removed status', function () {
    $this->actingAs($this->clerk)->get(route('external-cases.index', ['status' => 'pending_governorate']))->assertSessionHasErrors('status');
});
