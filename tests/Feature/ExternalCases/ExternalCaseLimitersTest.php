<?php

use App\Exceptions\ExportLimitReached;
use App\Models\Governorate;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeNationalId;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->gaza = Governorate::factory()->create();
});

it('puts the matching limiter on every external-case and batch route that needs one', function (string $route, string $limiter) {
    expect(Route::getRoutes()->getByName($route)->gatherMiddleware())->toContain('throttle:'.$limiter);
})->with([
    ['external-cases.letter', 'letter'],
    ['external-cases.show', 'details'],
    ['external-cases.lookup-person', 'external-case-lookup'],
    ['external-case-batches.show', 'details'],
    ['external-case-batches.pdf', 'letter'],
    ['external-case-batches.excel', 'export'],
    ['external-cases.export', 'export'],
    ['external-disbursements.show', 'disbursement-search'],
    ['external-disbursements.approve', 'disbursement-write'],
    ['external-disbursements.reject', 'disbursement-write'],
    ['external-disbursements.revert', 'disbursement-write'],
    ['external-cases.decision', 'search'],
    ['external-case-batches.store', 'search'],
    ['external-case-batches.index', 'search'],
    ['external-case-batches.create', 'search'],
]);

it('puts remember.confirm on every batch route, the list, the create screen, the pdf and the excel included', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($route): bool => str_starts_with((string) $route->getName(), 'external-case-batches.'));

    expect($routes->map->getName()->sort()->values()->all())->toBe(['external-case-batches.create', 'external-case-batches.excel', 'external-case-batches.index', 'external-case-batches.pdf', 'external-case-batches.show', 'external-case-batches.store']);
    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain('remember.confirm');
    }
});

it('answers 429 to the 121st letter request of a user within a minute', function () {
    $this->actingAs(Ext::user(['external_cases.print'], $this->gaza));

    foreach (range(1, 120) as $_) {
        $this->get(route('external-cases.letter', 999999))->assertNotFound();
    }

    $this->get(route('external-cases.letter', 999999))->assertStatus(429);
});

it('answers 429 to the 121st details request, a prefetch included', function () {
    $this->actingAs(Ext::user(['external_cases.view'], $this->gaza));

    foreach (range(1, 120) as $_) {
        $this->withHeaders(['Purpose' => 'prefetch'])->get(route('external-cases.show', 999999))->assertNotFound();
    }

    $this->withHeaders(['Purpose' => 'prefetch'])->get(route('external-cases.show', 999999))->assertStatus(429);
});

it('answers 429 to the 61st national-id lookup of a user within a minute', function () {
    $this->actingAs(Ext::user(['external_cases.create'], $this->gaza));

    foreach (range(1, 60) as $_) {
        $this->postJson(route('external-cases.lookup-person'), ['national_id' => FakeNationalId::withChecksum()])->assertSuccessful();
    }

    $this->postJson(route('external-cases.lookup-person'), ['national_id' => FakeNationalId::withChecksum()])
        ->assertStatus(429)->assertJsonPath('message', __('external_cases.lookup.throttled'));
});

it('does not report a refused export, an expected answer, to the exception log', function () {
    $handler = app(ExceptionHandler::class);

    expect($handler->shouldReport(ExportLimitReached::userBusy()))->toBeFalse()
        ->and($handler->shouldReport(ExportLimitReached::systemBusy()))->toBeFalse()
        ->and($handler->shouldReport(new RuntimeException('real fault')))->toBeTrue();
});
