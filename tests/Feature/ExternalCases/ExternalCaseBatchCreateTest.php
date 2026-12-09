<?php

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Services\ExternalCases\ExternalCaseBatchService;
use App\Services\OutgoingNumberService;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->batcher = Ext::user(['external_cases.view', 'external_cases.batch'], $this->alpha);
    $this->approved = fn (?Governorate $governorate = null) => ExternalCase::factory()->governorateApproved()->create(['governorate_id' => ($governorate ?? $this->alpha)->id]);
});

afterEach(fn () => FakeViteManifest::remove());

it('creates a numbered batch from approved requests and moves them to in-batch', function () {
    $cases = [($this->approved)(), ($this->approved)()];

    $response = $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => array_map(fn ($c) => $c->id, $cases)]);

    $batch = ExternalCaseBatch::query()->sole();
    $response->assertRedirect(route('external-case-batches.show', $batch));
    expect($batch->batch_number)->toBe(1)->and($batch->governorate_id)->toBe($this->alpha->id)->and($batch->created_by)->toBe($this->batcher->id);
    foreach ($cases as $case) {
        expect($case->fresh())->status->toBe(ExternalCaseStatus::InBatch)->batch_id->toBe($batch->id);
    }
});

it('numbers batches in their own series that never touches the case-study or external-case numbers', function () {
    foreach ([1, 2] as $_) {
        $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => [($this->approved)()->id]]);
    }

    $series = DB::table('document_sequences')->pluck('last_number', 'name');
    expect($series[OutgoingNumberService::EXTERNAL_BATCH_SEQUENCE])->toBe(2)
        ->and($series->has(OutgoingNumberService::SEQUENCE))->toBeFalse()
        ->and($series->has(OutgoingNumberService::EXTERNAL_CASE_SEQUENCE))->toBeFalse()
        ->and(ExternalCaseBatch::query()->orderBy('id')->pluck('batch_number')->all())->toBe([1, 2]);
});

it('refuses a request that is not approved, already batched, or of another governorate, and creates nothing', function (string $kind) {
    $other = match ($kind) {
        'pending' => ExternalCase::factory()->create(['governorate_id' => $this->alpha->id]),
        'declined' => ExternalCase::factory()->governorateDeclined()->create(['governorate_id' => $this->alpha->id]),
        'batched' => ExternalCase::factory()->governorateApproved()->create(['governorate_id' => $this->alpha->id, 'batch_id' => ExternalCaseBatch::factory()->create()->id]),
        'foreign' => ($this->approved)($this->north),
    };

    $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => [($this->approved)()->id, $other->id]])
        ->assertSessionHasErrors(['case_ids' => __('external_cases.batch.unavailable')]);

    expect(ExternalCaseBatch::query()->where('governorate_id', $this->alpha->id)->count())->toBe(0)
        ->and(DB::table('document_sequences')->where('name', OutgoingNumberService::EXTERNAL_BATCH_SEQUENCE)->value('last_number'))->toBeNull();
})->with(['pending', 'declined', 'batched', 'foreign']);

it('does not let a second batch take a request the first one already took', function () {
    $case = ($this->approved)();
    $rival = Ext::user(['external_cases.view', 'external_cases.batch'], $this->alpha);

    $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => [$case->id]])->assertRedirect();
    $this->actingAs($rival)->post(route('external-case-batches.store'), ['case_ids' => [$case->id]])->assertSessionHasErrors('case_ids');

    expect(ExternalCaseBatch::query()->count())->toBe(1)->and($case->fresh()->batch_id)->toBe(ExternalCaseBatch::query()->value('id'));
});

it('locks the request rows with FOR UPDATE before it numbers the batch', function () {
    $case = ($this->approved)();
    DB::enableQueryLog();

    app(ExternalCaseBatchService::class)->create([$case->id], $this->batcher);

    $queries = array_column(DB::getQueryLog(), 'query');
    $lock = collect($queries)->search(fn (string $q) => str_contains($q, 'from `external_cases`') && str_contains($q, 'for update'));
    $number = collect($queries)->search(fn (string $q) => str_contains($q, 'document_sequences') && str_contains($q, 'for update'));
    expect($lock)->not->toBeFalse()->and($number)->not->toBeFalse()->and($lock)->toBeLessThan($number);
});

it('rolls the number back with the batch when a request is no longer available', function () {
    $case = ($this->approved)();
    $case->update(['status' => ExternalCaseStatus::GovernorateDeclined]);

    expect(fn () => app(ExternalCaseBatchService::class)->create([$case->id], $this->batcher))->toThrow(ValidationException::class);
    expect(DB::table('document_sequences')->where('name', OutgoingNumberService::EXTERNAL_BATCH_SEQUENCE)->count())->toBe(0);
});

it('refuses an empty choice, too many requests and a user with no governorate', function () {
    $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => []])->assertSessionHasErrors('case_ids');
    $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => range(1, ExternalCaseBatchService::MAX_CASES + 1)])->assertSessionHasErrors('case_ids');

    $noGovernorate = Ext::user(['external_cases.view', 'external_cases.batch', 'external_cases.all_governorates']);
    $this->actingAs($noGovernorate)->post(route('external-case-batches.store'), ['case_ids' => [($this->approved)()->id]])->assertForbidden();
    expect(fn () => app(ExternalCaseBatchService::class)->create([($this->approved)()->id], $noGovernorate))->toThrow(ValidationException::class);
});

it('audits the batch and each request in the same transaction and bumps the data version', function () {
    $case = ($this->approved)();
    $before = DataVersion::current();

    $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => [$case->id]]);

    $batch = ExternalCaseBatch::query()->sole();
    $created = Activity::query()->where('subject_type', ExternalCaseBatch::class)->where('event', 'created')->sole();
    $moved = Activity::query()->where('subject_type', ExternalCase::class)->where('event', 'status_changed')->sole();
    expect($created->subject_id)->toBe($batch->id)->and($created->attribute_changes['attributes']['batch_number'])->toBe(1)
        ->and($moved->attribute_changes['attributes']['status'])->toBe('in_batch')->and($moved->attribute_changes['attributes']['batch_id'])->toBe($batch->id)
        ->and(DataVersion::current())->toBeGreaterThan($before);
});

it('offers only the own governorate approved requests that are in no batch', function () {
    $mine = ($this->approved)();
    ($this->approved)($this->north);
    ExternalCase::factory()->create(['governorate_id' => $this->alpha->id]);
    ExternalCase::factory()->governorateApproved()->create(['governorate_id' => $this->alpha->id, 'batch_id' => ExternalCaseBatch::factory()->create()->id]);

    $this->actingAs($this->batcher)->get(route('external-case-batches.create'))->assertInertia(fn ($page) => $page
        ->component('external-cases/batches/create')
        ->has('candidates.data', 1)
        ->where('candidates.data.0.id', $mine->id));
});

it('shows an empty list to a user with no governorate', function () {
    ($this->approved)();

    $this->actingAs(Ext::user(['external_cases.batch']))->get(route('external-case-batches.create'))
        ->assertInertia(fn ($page) => $page->where('candidates.total', 0));
});

it('refuses a user without the batch permission', function () {
    $this->actingAs(Ext::user(['external_cases.view'], $this->alpha))->post(route('external-case-batches.store'), ['case_ids' => [($this->approved)()->id]])->assertForbidden();
    $this->actingAs(Ext::user(['external_cases.view'], $this->alpha))->get(route('external-case-batches.create'))->assertForbidden();
});
