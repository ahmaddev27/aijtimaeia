<?php

use App\Models\DataReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExplainAssertions;

uses(RefreshDatabase::class, ExplainAssertions::class);

beforeEach(fn () => DataReview::factory()->count(30)->create());

it('serves the open list from idx_data_reviews_status_type with type=ref', function () {
    $query = DataReview::query()->where('status', 'open')->where('type', 'name_conflict')->orderBy('id')->limit(50);

    $this->assertNoFullScan($query);
    $this->assertAccessPath($query, 'data_reviews', 'idx_data_reviews_status_type', ['ref']);
});

it('serves the open list without a type filter from the same index', function () {
    $query = DataReview::query()->where('status', 'open')->orderBy('id')->limit(50);

    $this->assertUsesIndex($query, 'idx_data_reviews_status_type');
});
