<?php

use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
    $this->gaza = Governorate::factory()->create();
    $this->north = Governorate::factory()->create();
    $this->gazaCase = ExternalCase::factory()->create(['governorate_id' => $this->gaza->id, 'outgoing_number' => 11, 'outgoing_year' => 2026, 'letter_date' => '2026-02-10']);
    $this->northCase = ExternalCase::factory()->governorateApproved()->create(['governorate_id' => $this->north->id, 'outgoing_number' => 12, 'outgoing_year' => 2026, 'letter_date' => '2026-03-10']);
});

afterEach(fn () => FakeViteManifest::remove());

function listedExternalCaseIds($response): array
{
    return collect($response->viewData('page')['props']['cases']['data'])->pluck('id')->sort()->values()->all();
}

function allGovernorates()
{
    return Ext::user(['external_cases.view', 'external_cases.all_governorates']);
}

it('lists only the own governorate for a scoped user', function () {
    $response = $this->actingAs(Ext::clerk($this->gaza))->get(route('external-cases.index'))->assertOk();

    expect(listedExternalCaseIds($response))->toBe([$this->gazaCase->id]);
});

it('lists nothing for a user with no governorate', function () {
    $response = $this->actingAs(Ext::user(['external_cases.view']))->get(route('external-cases.index'))->assertOk();

    expect(listedExternalCaseIds($response))->toBe([]);
});

it('ignores a governorate filter that points outside the scope', function () {
    $response = $this->actingAs(Ext::clerk($this->gaza))->get(route('external-cases.index', ['governorate_id' => $this->north->id]));

    expect(listedExternalCaseIds($response))->toBe([]);
});

it('lists every governorate for all_governorates and filters by governorate', function () {
    $this->actingAs(allGovernorates());

    expect(listedExternalCaseIds($this->get(route('external-cases.index'))))->toBe([$this->gazaCase->id, $this->northCase->id])
        ->and(listedExternalCaseIds($this->get(route('external-cases.index', ['governorate_id' => $this->north->id]))))->toBe([$this->northCase->id]);
});

it('filters by status, period and outgoing number', function () {
    $this->actingAs(allGovernorates());

    expect(listedExternalCaseIds($this->get(route('external-cases.index', ['status' => 'governorate_approved']))))->toBe([$this->northCase->id])
        ->and(listedExternalCaseIds($this->get(route('external-cases.index', ['date_from' => '2026-03-01', 'date_to' => '2026-03-31']))))->toBe([$this->northCase->id])
        ->and(listedExternalCaseIds($this->get(route('external-cases.index', ['outgoing_number' => '11/2026']))))->toBe([$this->gazaCase->id])
        ->and(listedExternalCaseIds($this->get(route('external-cases.index', ['outgoing_number' => '12', 'outgoing_year' => 2025]))))->toBe([]);
});

it('searches by name and by national id inside the scope', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->gaza->id, 'full_name' => 'سامر خليل منصور', 'search_name' => 'سامر خليل منصور']);
    $target = ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $this->gaza->id]);
    $this->actingAs(Ext::clerk($this->gaza));

    expect(listedExternalCaseIds($this->get(route('external-cases.index', ['q' => 'خليل سامر']))))->toBe([$target->id])
        ->and(listedExternalCaseIds($this->get(route('external-cases.index', ['q' => $person->national_id]))))->toBe([$target->id]);
});

it('does not leak another governorate through the search', function () {
    $person = ExternalPerson::factory()->create(['governorate_id' => $this->north->id]);
    ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $this->north->id]);

    $response = $this->actingAs(Ext::clerk($this->gaza))->get(route('external-cases.index', ['q' => $person->national_id]));

    expect(listedExternalCaseIds($response))->toBe([]);
});

it('offers the governorate options only to all_governorates', function () {
    $this->actingAs(Ext::clerk($this->gaza))->get(route('external-cases.index'))
        ->assertInertia(fn ($page) => $page->where('options.governorates', [])->where('can.all_governorates', false));
    $this->actingAs(allGovernorates())->get(route('external-cases.index'))
        ->assertInertia(fn ($page) => $page->where('can.all_governorates', true)->has('options.governorates', 2));
});

it('forbids the list without external_cases.view', function () {
    $this->actingAs(Ext::user(['external_cases.create'], $this->gaza))->get(route('external-cases.index'))->assertForbidden();
});
