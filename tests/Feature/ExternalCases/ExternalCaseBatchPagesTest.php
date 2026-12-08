<?php

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->gaza = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->batch = ExternalCaseBatch::factory()->create(['governorate_id' => $this->gaza->id, 'batch_number' => 7, 'batch_year' => 2026]);
    $this->foreign = ExternalCaseBatch::factory()->create(['governorate_id' => $this->north->id, 'batch_number' => 8, 'batch_year' => 2026]);
    $this->viewer = Ext::user(['external_cases.view'], $this->gaza);
});

afterEach(fn () => FakeViteManifest::remove());

function batchedCase(ExternalCaseBatch $batch, string $amount, Currency $currency): ExternalCase
{
    return ExternalCase::factory()->create([
        'governorate_id' => $batch->governorate_id, 'batch_id' => $batch->id, 'status' => ExternalCaseStatus::InBatch,
        'amount' => $amount, 'currency' => $currency,
        'person_snapshot' => ['full_name' => 'اسم تجريبي', 'national_id' => FakeNationalId::withChecksum()],
    ]);
}

it('lists only the batches of the user governorate with totals per currency and never one sum', function () {
    batchedCase($this->batch, '100', Currency::Usd);
    batchedCase($this->batch, '50.50', Currency::Usd);
    batchedCase($this->batch, '200', Currency::Ils);

    $this->actingAs($this->viewer)->get(route('external-case-batches.index'))->assertInertia(fn ($page) => $page
        ->component('external-cases/batches/index')
        ->has('batches.data', 1)
        ->where('batches.data.0.number', '7/2026')
        ->where('batches.data.0.cases_count', 3)
        ->has('batches.data.0.totals', 2)
        ->where('batches.data.0.totals.0.currency', 'ILS')
        ->where('batches.data.0.totals.1.currency', 'USD')
        ->where('batches.data.0.totals.1.total', '150.50'));
});

it('shows a user with no governorate nothing and an all-governorates user everything', function () {
    $this->actingAs(Ext::user(['external_cases.view']))->get(route('external-case-batches.index'))->assertInertia(fn ($page) => $page->has('batches.data', 0));
    $this->actingAs(Ext::user(['external_cases.view', 'external_cases.all_governorates']))->get(route('external-case-batches.index'))
        ->assertInertia(fn ($page) => $page->has('batches.data', 2));
});

it('filters by number alone (current year), by number and year, by governorate for an all-governorates user', function () {
    $all = Ext::user(['external_cases.view', 'external_cases.all_governorates']);
    $this->actingAs($all);

    $this->get(route('external-case-batches.index', ['batch_number' => '7', 'batch_year' => 2026]))->assertInertia(fn ($page) => $page->has('batches.data', 1)->where('batches.data.0.id', $this->batch->id));
    $this->get(route('external-case-batches.index', ['batch_number' => '8/2026']))->assertInertia(fn ($page) => $page->has('batches.data', 1)->where('batches.data.0.id', $this->foreign->id));
    $this->get(route('external-case-batches.index', ['batch_year' => 2026, 'governorate_id' => $this->north->id]))->assertInertia(fn ($page) => $page->has('batches.data', 1));
    $this->get(route('external-case-batches.index', ['batch_year' => 2050]))->assertInertia(fn ($page) => $page->has('batches.data', 0));
});

it('shows a batch with its requests from the frozen data, numbered', function () {
    $case = batchedCase($this->batch, '120', Currency::Usd);

    $this->actingAs($this->viewer)->get(route('external-case-batches.show', $this->batch))->assertInertia(fn ($page) => $page
        ->component('external-cases/batches/show')
        ->where('batch.number', '7/2026')
        ->where('cases.0.serial', 1)
        ->where('cases.0.id', $case->id)
        ->where('cases.0.person_name', 'اسم تجريبي')
        ->where('cases.0.amount_text', '120 دولار')
        ->where('can.print', false)->where('can.export', false));
});

it('offers print and export only with their permissions', function () {
    $user = Ext::user(['external_cases.view', 'external_cases.print', 'external_cases.export'], $this->gaza);

    $this->actingAs($user)->get(route('external-case-batches.show', $this->batch))->assertInertia(fn ($page) => $page->where('can.print', true)->where('can.export', true));
});

it('answers 403 for the batch of another governorate by direct url on every batch route', function () {
    $user = Ext::user(['external_cases.view', 'external_cases.print', 'external_cases.export'], $this->gaza);

    foreach (['external-case-batches.show', 'external-case-batches.pdf', 'external-case-batches.excel'] as $name) {
        $this->actingAs($user)->get(route($name, $this->foreign))->assertForbidden();
    }
});

it('answers 403 without the route permission, 403 for an unknown batch to a governorate user and 404 to an all-governorates user', function () {
    $none = Ext::user([], $this->gaza);

    foreach (['external-case-batches.index' => [], 'external-case-batches.show' => [$this->batch], 'external-case-batches.pdf' => [$this->batch], 'external-case-batches.excel' => [$this->batch]] as $name => $params) {
        $this->actingAs($none)->get(route($name, $params))->assertForbidden();
    }

    $this->actingAs($this->viewer)->get(route('external-case-batches.show', 999999))->assertForbidden();
    $this->actingAs(Ext::user(['external_cases.view', 'external_cases.all_governorates']))->get(route('external-case-batches.show', 999999))->assertNotFound();
});

it('blocks a user with no governorate from every batch by direct url', function () {
    $user = Ext::user(['external_cases.view', 'external_cases.print', 'external_cases.export']);

    foreach (['external-case-batches.show', 'external-case-batches.pdf', 'external-case-batches.excel'] as $name) {
        $this->actingAs($user)->get(route($name, $this->batch))->assertForbidden();
    }
});

it('shows the batch number on the request page and links the batch', function () {
    $case = batchedCase($this->batch, '10', Currency::Usd);

    $this->actingAs($this->viewer)->get(route('external-cases.show', $case))->assertInertia(fn ($page) => $page
        ->where('case.batch.number', '7/2026')->where('case.batch.id', $this->batch->id));
});
