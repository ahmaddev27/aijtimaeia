<?php

use App\Enums\CaseStudyStatus;
use App\Services\PersonSearchService;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQueryClassifier;
use Illuminate\Support\Facades\DB;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// Q5e: persons that have a study in a status, `id IN (SELECT person_id FROM case_studies WHERE status = ?)`.
beforeEach(fn () => ExplainDataset::seeded());

afterAll(fn () => ExplainDataset::purge());

it('Q5e: serves the has-a-study filter without a full scan', function (CaseStudyStatus $status) {
    $captured = [];
    DB::listen(function ($executed) use (&$captured) {
        if (str_contains($executed->sql, 'case_studies')) {
            $captured[] = [$executed->sql, $executed->bindings];
        }
    });

    app(PersonSearchService::class)->search(new PersonSearchCriteria(
        app(SearchQueryClassifier::class)->classify(''),
        new PersonSearchFilters(caseStudyStatus: $status),
        'full_name', 'asc', 1, 50,
    ));

    expect($captured)->not->toBeEmpty();
    foreach ($captured as [$sql, $bindings]) {
        $this->assertNoFullScan($sql, $bindings);
    }
})->with([CaseStudyStatus::Pending, CaseStudyStatus::Disbursed]);
