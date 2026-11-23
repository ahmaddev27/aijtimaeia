<?php

use App\Jobs\RecomputeSearchNamesJob;
use App\Models\Person;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

it('rebuilds stale search names, soft-deleted people included, and bumps the data version once', function () {
    $stale = Person::factory()->create(['full_name' => 'أحمد مَراة', 'search_name' => 'قديم']);
    $deleted = Person::factory()->create(['full_name' => 'سلمى أبو عين', 'search_name' => 'قديم']);
    $deleted->delete();
    $fresh = Person::factory()->create(['full_name' => 'سامي']);
    $updatedAt = $stale->fresh()->updated_at;
    $before = DataVersion::current();

    (new RecomputeSearchNamesJob)->handle();

    expect($stale->fresh()->search_name)->toBe(ArabicNormalizer::forSearch('أحمد مَراة'))
        ->and(Person::withTrashed()->find($deleted->id)->search_name)->toBe(ArabicNormalizer::forSearch('سلمى أبو عين'))
        ->and($fresh->fresh()->search_name)->toBe(ArabicNormalizer::forSearch('سامي'))
        ->and($stale->fresh()->updated_at->equalTo($updatedAt))->toBeTrue()
        ->and(DataVersion::current())->toBe($before + 1);
});

it('declares the low queue, tries and backoff', function () {
    $job = new RecomputeSearchNamesJob;

    expect($job->queue)->toBe('low')->and($job->tries)->toBeGreaterThan(1)->and($job->backoff)->not->toBeEmpty();
});

it('is started only by the artisan command, which just dispatches it', function () {
    Queue::fake();

    $this->artisan('persons:recompute-search-names')->assertSuccessful();

    Queue::assertPushedOn('low', RecomputeSearchNamesJob::class);
});
