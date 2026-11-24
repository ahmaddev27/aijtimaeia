<?php

use App\Enums\DataReviewResolution;
use App\Enums\DataReviewStatus;
use App\Models\DataReview;
use App\Models\User;
use App\Services\DataReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ImportFixtures\ImportScenario;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->scenario = new ImportScenario;
});

afterEach(fn () => $this->scenario->cleanup());

/** @return array<string, mixed> */
function importScenario(ImportScenario $scenario): array
{
    expect(Artisan::call('persons:import', $scenario->options()))->toBe(0);

    return json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
}

/** @return array<int, string> */
function reviewStatuses(): array
{
    return DataReview::query()->orderBy('id')->get(['id', 'status'])->mapWithKeys(fn ($r) => [$r->id => $r->status->value])->all();
}

it('does not reopen or recreate a resolved or dismissed item when the import runs again', function () {
    importScenario($this->scenario);
    $reviewer = User::factory()->create();
    $items = DataReview::query()->orderBy('id')->get(['id', 'person_id']);
    expect($items->count())->toBeGreaterThan(1);

    $service = app(DataReviewService::class);
    foreach ($items as $index => $item) {
        $resolution = $index % 2 === 0 || $item->person_id === null ? DataReviewResolution::Dismissed : DataReviewResolution::KeepExisting;
        $service->resolve($item->id, $resolution, null, null, $reviewer->id);
    }
    $closed = reviewStatuses();

    $second = importScenario($this->scenario);

    expect($second['counters']['reviews_created'])->toBe(0)
        ->and(DataReview::query()->where('status', DataReviewStatus::Open)->count())->toBe(0)
        ->and(reviewStatuses())->toBe($closed);
});
