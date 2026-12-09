<?php

use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\CommittedData;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

// InnoDB FULLTEXT only sees committed rows, so this cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});

afterEach(fn () => FakeViteManifest::remove());

// Truncation only runs before each test: leave the tables empty for the transaction-based suites that follow.
afterAll(fn () => CommittedData::purge());

it('searches by name and by national id inside the scope', function () {
    $alpha = Governorate::factory()->create();
    $person = ExternalPerson::factory()->create(['governorate_id' => $alpha->id, 'full_name' => 'سامر خليل منصور', 'search_name' => 'سامر خليل منصور']);
    $target = ExternalCase::factory()->create(['external_person_id' => $person->id, 'governorate_id' => $alpha->id]);
    ExternalCase::factory()->create(['governorate_id' => $alpha->id]);
    $this->actingAs(Ext::clerk($alpha));

    $idsOf = fn ($response): array => collect($response->viewData('page')['props']['cases']['data'])->pluck('id')->all();

    expect($idsOf($this->get(route('external-cases.index', ['q' => 'خليل سامر']))))->toBe([$target->id])
        ->and($idsOf($this->get(route('external-cases.index', ['q' => $person->national_id]))))->toBe([$target->id]);
});
