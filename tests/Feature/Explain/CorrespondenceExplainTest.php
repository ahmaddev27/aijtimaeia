<?php

use App\Enums\Currency;
use App\Repositories\Eloquent\EloquentCorrespondenceRepository;
use App\Repositories\Eloquent\EloquentCorrespondenceStudyRepository;
use App\Services\Search\SearchQueryClassifier;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The queries of the correspondences (#247), built by the repositories the screens use, on the shared volume.
beforeEach(function () {
    $this->probe = ExplainDataset::seeded()->probe;
    $this->letters = app(EloquentCorrespondenceRepository::class);
    $this->studies = app(EloquentCorrespondenceStudyRepository::class);
});

afterAll(fn () => ExplainDataset::purge());

it('reads the eligible studies of a governorate and a currency without a full scan', function (?string $search) {
    $person = app(SearchQueryClassifier::class)->classify($search);
    $query = $this->studies->pageQuery($this->probe['case_study_governorate_id'], Currency::Usd, $person);

    $this->assertNoFullScan($query);
})->with([
    'no search' => [null],
    'a name' => ['سامر النموذجي'],
]);

it('lists the letters newest first from the primary key', function () {
    $this->assertNoFullScan($this->letters->listQuery()->limit(25));
});

it('finds the earlier letters of a page of studies through the study index', function () {
    $this->assertNoFullScan($this->letters->numbersQuery([1, 2, 3]));
});
