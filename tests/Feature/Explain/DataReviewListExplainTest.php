<?php

use App\Models\DataReview;
use Tests\Support\Explain\ExplainDataset;
use Tests\Support\ExplainAssertions;

uses(ExplainAssertions::class);

// The review screen's list (Q12) on the shared large dataset, built with the same columns, filters and ordering
// as EloquentDataReviewRepository, so a change to the screen's query shows up here.
beforeEach(fn () => ExplainDataset::seeded());

afterAll(fn () => ExplainDataset::purge());

it('serves the open list filtered by type from idx_data_reviews_status_type with type=ref', function () {
    $query = DataReview::query()->select(['id', 'type', 'status', 'person_id', 'field'])
        ->where('status', 'open')->where('type', 'name_conflict')->orderBy('id')->limit(50);

    $this->assertAccessPath($query, 'data_reviews', 'idx_data_reviews_status_type', ['ref']);
});

it('serves the open list without a type filter from the same index', function () {
    $query = DataReview::query()->select(['id', 'type', 'status', 'person_id', 'field'])
        ->where('status', 'open')->orderBy('id')->limit(50);

    $this->assertAccessPath($query, 'data_reviews', 'idx_data_reviews_status_type', ['ref']);
});

it('keeps the field filter on top of the same index', function () {
    $query = DataReview::query()->select(['id', 'field'])
        ->where('status', 'open')->where('type', 'name_conflict')->where('field', 'full_name')->orderBy('id')->limit(50);

    $this->assertAccessPath($query, 'data_reviews', 'idx_data_reviews_status_type', ['ref']);
});

it('serves the per-person filter and the review counts from idx_data_reviews_person', function () {
    $list = DataReview::query()->select(['id', 'type', 'status', 'person_id', 'field'])
        ->where('status', 'open')->where('person_id', 1)->orderBy('id')->limit(50);
    $counts = DataReview::query()->toBase()->where('person_id', 1)->where('status', 'open')->groupBy('type')->selectRaw('type, count(*) as total');

    $this->assertAccessPath($list, 'data_reviews', 'idx_data_reviews_person', ['ref']);
    $this->assertAccessPath($counts, 'data_reviews', 'idx_data_reviews_person', ['ref']);
});
