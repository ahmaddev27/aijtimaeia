<?php

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->alpha = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->viewer = Ext::user(['disbursements.view'], $this->alpha);
    $this->case = ExternalCase::factory()->create([
        'governorate_id' => $this->alpha->id, 'outgoing_number' => 4321, 'outgoing_year' => 2026, 'status' => ExternalCaseStatus::InBatch,
        'batch_id' => ExternalCaseBatch::factory()->create(['governorate_id' => $this->alpha->id])->id, 'amount' => 80, 'currency' => Currency::Ils,
    ]);
});
afterEach(fn () => FakeViteManifest::remove());

it('offers both sections and opens on the structure', function () {
    $this->actingAs($this->viewer)->get(route('disbursements.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('disbursements/index')
        ->where('section', 'structure')
        ->where('sections', [['value' => 'structure', 'label' => 'الهيكل'], ['value' => 'external', 'label' => 'حالات إنسانية']]));
});

it('finds a humanitarian case by its own outgoing number and shows its card', function () {
    $this->actingAs($this->viewer)->get(route('disbursements.index', ['section' => 'external', 'number' => '4321/2026']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('section', 'external')
            ->where('searched', true)
            ->where('card.id', $this->case->id)
            ->where('card.section', 'external')
            ->where('card.currency', 'ILS')
            ->where('card.status.value', 'in_batch')
            ->where('card.actions', ['approve' => false, 'reject' => false, 'revert' => false]));
});

it('reads a bare number as the current business year', function () {
    $case = ExternalCase::factory()->create(['governorate_id' => $this->alpha->id, 'outgoing_number' => 777, 'outgoing_year' => BusinessTime::year()]);

    $this->actingAs($this->viewer)->get(route('disbursements.index', ['section' => 'external', 'number' => '٧٧٧']))
        ->assertInertia(fn (Assert $page) => $page->where('card.id', $case->id));
});

it('does not look in the structure when the section is humanitarian, and the other way round', function () {
    $study = CaseStudy::factory()->create(['outgoing_number' => 4321, 'outgoing_year' => 2026]);

    $this->actingAs($this->viewer)->get(route('disbursements.index', ['section' => 'external', 'number' => '4321/2026']))
        ->assertInertia(fn (Assert $page) => $page->where('card.id', $this->case->id)->where('card.section', 'external'));
    $this->actingAs($this->viewer)->get(route('disbursements.index', ['number' => '4321/2026']))
        ->assertInertia(fn (Assert $page) => $page->where('section', 'structure')->where('card.id', $study->id));
});

it('does not reveal another governorate: its number is simply not found', function () {
    $this->actingAs(Ext::user(['disbursements.view'], $this->north))->get(route('disbursements.index', ['section' => 'external', 'number' => '4321/2026']))
        ->assertOk()->assertInertia(fn (Assert $page) => $page->where('searched', true)->where('card', null));
    $this->actingAs(Ext::user(['disbursements.view']))->get(route('disbursements.index', ['section' => 'external', 'number' => '4321/2026']))
        ->assertInertia(fn (Assert $page) => $page->where('card', null));
});

it('rejects an input that is not an outgoing number, in Arabic', function (string $input) {
    $this->actingAs($this->viewer)->get(route('disbursements.index', ['section' => 'external', 'number' => $input]))
        ->assertSessionHasErrors(['number' => __('disbursements.validation.external_number')]);
})->with(['a name' => 'اسم تجريبي', 'letters' => 'abc', 'a path' => '1/2/3']);

it('rejects an unknown section', function () {
    $this->actingAs($this->viewer)->get(route('disbursements.index', ['section' => 'other']))->assertSessionHasErrors('section');
});

it('finds nothing for a case that has no number match', function () {
    $this->actingAs($this->viewer)->get(route('disbursements.index', ['section' => 'external', 'number' => '1/2026']))
        ->assertInertia(fn (Assert $page) => $page->where('searched', true)->where('card', null));
});
