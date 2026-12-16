<?php

use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Services\ExternalCases\ExternalCaseBatchService;
use App\Services\OutgoingNumberService;
use App\Support\DataVersion;
use Illuminate\Auth\Access\AuthorizationException;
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
        'disbursed' => ExternalCase::factory()->disbursed()->create(['governorate_id' => $this->alpha->id]),
        'rejected' => ExternalCase::factory()->rejected()->create(['governorate_id' => $this->alpha->id]),
        'batched' => ExternalCase::factory()->governorateApproved()->create(['governorate_id' => $this->alpha->id, 'batch_id' => ExternalCaseBatch::factory()->create()->id]),
        'foreign' => ($this->approved)($this->north),
    };

    $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => [($this->approved)()->id, $other->id]])
        ->assertSessionHasErrors(['case_ids' => __('external_cases.batch.unavailable')]);

    expect(ExternalCaseBatch::query()->where('governorate_id', $this->alpha->id)->count())->toBe(0)
        ->and(DB::table('document_sequences')->where('name', OutgoingNumberService::EXTERNAL_BATCH_SEQUENCE)->value('last_number'))->toBeNull();
})->with(['disbursed', 'rejected', 'batched', 'foreign']);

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
    $case->update(['status' => ExternalCaseStatus::Disbursed]);

    expect(fn () => app(ExternalCaseBatchService::class)->create([$case->id], $this->batcher))->toThrow(ValidationException::class);
    expect(DB::table('document_sequences')->where('name', OutgoingNumberService::EXTERNAL_BATCH_SEQUENCE)->count())->toBe(0);
});

it('refuses an empty choice, too many requests and a user who reaches no governorate', function () {
    $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => []])->assertSessionHasErrors('case_ids');
    $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['case_ids' => range(1, ExternalCaseBatchService::MAX_CASES + 1)])->assertSessionHasErrors('case_ids');

    $nobody = Ext::user(['external_cases.view', 'external_cases.batch']);
    $this->actingAs($nobody)->post(route('external-case-batches.store'), ['case_ids' => [($this->approved)()->id]])->assertForbidden();
    expect(fn () => app(ExternalCaseBatchService::class)->create([($this->approved)()->id], $nobody))->toThrow(ValidationException::class);
});

it('lets a user with all governorates batch for the one they choose', function () {
    $reader = Ext::user(['external_cases.view', 'external_cases.batch', 'external_cases.all_governorates']);
    $case = ($this->approved)($this->north);
    ($this->approved)();

    $this->actingAs($reader)->post(route('external-case-batches.store'), ['governorate_id' => $this->north->id, 'case_ids' => [$case->id]])
        ->assertRedirect();

    $batch = ExternalCaseBatch::query()->sole();
    expect($batch->governorate_id)->toBe($this->north->id)->and($case->fresh()->batch_id)->toBe($batch->id);
});

it('needs the governorate from a user with all governorates and never mixes governorates in one batch', function () {
    $reader = Ext::user(['external_cases.view', 'external_cases.batch', 'external_cases.all_governorates']);
    $mine = ($this->approved)();
    $foreign = ($this->approved)($this->north);

    $this->actingAs($reader)->post(route('external-case-batches.store'), ['case_ids' => [$mine->id]])->assertSessionHasErrors('governorate_id');
    $this->actingAs($reader)->post(route('external-case-batches.store'), ['governorate_id' => $this->alpha->id, 'case_ids' => [$mine->id, $foreign->id]])
        ->assertSessionHasErrors(['case_ids' => __('external_cases.batch.unavailable')]);

    expect(ExternalCaseBatch::query()->count())->toBe(0);
});

it('refuses a governorate the user does not reach or that is inactive', function () {
    $case = ($this->approved)($this->north);
    $reader = Ext::user(['external_cases.view', 'external_cases.batch', 'external_cases.all_governorates']);
    $closed = Governorate::factory()->create(['is_active' => false]);

    $this->actingAs($this->batcher)->post(route('external-case-batches.store'), ['governorate_id' => $this->north->id, 'case_ids' => [$case->id]])
        ->assertSessionHasErrors(['governorate_id' => __('external_cases.batch.governorate_forbidden')]);
    $this->actingAs($reader)->post(route('external-case-batches.store'), ['governorate_id' => $closed->id, 'case_ids' => [$case->id]])
        ->assertSessionHasErrors(['governorate_id' => __('external_cases.batch.governorate_invalid')]);
    expect(fn () => app(ExternalCaseBatchService::class)->create([$case->id], $this->batcher, $this->north->id))->toThrow(AuthorizationException::class);

    expect(ExternalCaseBatch::query()->count())->toBe(0);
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
    ExternalCase::factory()->disbursed()->create(['governorate_id' => $this->alpha->id]);
    ExternalCase::factory()->governorateApproved()->create(['governorate_id' => $this->alpha->id, 'batch_id' => ExternalCaseBatch::factory()->create()->id]);

    $this->actingAs($this->batcher)->get(route('external-case-batches.create'))->assertInertia(fn ($page) => $page
        ->component('external-cases/batches/create')
        ->has('candidates.data', 1)
        ->where('candidates.data.0.id', $mine->id));
});

it('shows an empty list to a user who reaches no governorate', function () {
    ($this->approved)();

    $this->actingAs(Ext::user(['external_cases.batch']))->get(route('external-case-batches.create'))
        ->assertInertia(fn ($page) => $page->where('candidates.total', 0)->where('governorates', []));
});

it('offers a user with all governorates the list and only the chosen governorate requests', function () {
    $reader = Ext::user(['external_cases.view', 'external_cases.batch', 'external_cases.all_governorates']);
    ($this->approved)();
    $north = ($this->approved)($this->north);

    $this->actingAs($reader)->get(route('external-case-batches.create'))->assertInertia(fn ($page) => $page
        ->where('candidates.total', 0)->where('candidates.governorate_id', null)
        ->has('governorates', Governorate::query()->count()));
    $this->actingAs($reader)->get(route('external-case-batches.create', ['governorate_id' => $this->north->id]))->assertInertia(fn ($page) => $page
        ->has('candidates.data', 1)->where('candidates.data.0.id', $north->id)->where('candidates.governorate_id', $this->north->id));
    $this->actingAs($reader)->get(route('external-case-batches.create', ['governorate_id' => 999999]))->assertSessionHasErrors('governorate_id');
});

it('sends a refused governorate choice back to the create page, with the message, whatever the referer', function () {
    $reader = Ext::user(['external_cases.view', 'external_cases.batch', 'external_cases.all_governorates']);

    foreach ([$reader, $this->batcher] as $user) {
        $bad = $user === $reader ? 999999 : $this->north->id;

        $this->actingAs($user)->from(route('external-case-batches.index'))
            ->get(route('external-case-batches.create', ['governorate_id' => $bad]))
            ->assertRedirect(route('external-case-batches.create'))
            ->assertSessionHasErrors('governorate_id');
    }

    $this->actingAs($reader)->followingRedirects()->get(route('external-case-batches.create', ['governorate_id' => 999999]))
        ->assertInertia(fn ($page) => $page->component('external-cases/batches/create')
            ->where('errors.governorate_id', __('external_cases.batch.governorate_invalid')));
});

it('keeps a governorate user on their own governorate and offers no choice', function () {
    ($this->approved)($this->north);

    $this->actingAs($this->batcher)->get(route('external-case-batches.create'))->assertInertia(fn ($page) => $page->where('governorates', [])->where('candidates.governorate_id', $this->alpha->id));
    $this->actingAs($this->batcher)->get(route('external-case-batches.create', ['governorate_id' => $this->north->id]))->assertSessionHasErrors('governorate_id');
});

it('refuses a user without the batch permission', function () {
    $this->actingAs(Ext::user(['external_cases.view'], $this->alpha))->post(route('external-case-batches.store'), ['case_ids' => [($this->approved)()->id]])->assertForbidden();
    $this->actingAs(Ext::user(['external_cases.view'], $this->alpha))->get(route('external-case-batches.create'))->assertForbidden();
});
