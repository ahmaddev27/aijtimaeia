<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

it('puts the right limiter on each route that had none', function (string $route, string $limiter) {
    $middleware = Route::getRoutes()->getByName($route)->gatherMiddleware();

    expect($middleware)->toContain("throttle:$limiter");
})->with([
    'person edit form' => ['persons.edit', 'details'],
    'case studies list' => ['case-studies.index', 'search'],
    'case study show' => ['case-studies.show', 'details'],
    'case study person search' => ['case-studies.person.search', 'case-study-names'],
    'case study person replace' => ['case-studies.person.update', 'disbursement-write'],
    'data review export' => ['admin.data-reviews.export', 'export'],
    'case study import page' => ['case-studies.import.create', 'details'],
    'case study import template' => ['case-studies.import.template', 'details'],
    'case study import preview' => ['case-studies.import.preview', 'case-study-import'],
    'case study import store' => ['case-studies.import.store', 'case-study-import'],
    'sheet check page' => ['sheet-check.index', 'sheet-check'],
    'sheet check' => ['sheet-check.check', 'sheet-check'],
    'sheet check download' => ['sheet-check.export', 'export'],
    'structure check page' => ['structure-check.index', 'sheet-check'],
    'structure check' => ['structure-check.check', 'sheet-check'],
    'structure check download' => ['structure-check.export', 'export'],
    'saved lists page' => ['saved-lists.index', 'details'],
    'saved list create page' => ['saved-lists.create', 'details'],
    'saved list preview' => ['saved-lists.preview', 'saved-lists'],
    'saved list save' => ['saved-lists.store', 'saved-lists'],
    'saved list page' => ['saved-lists.show', 'details'],
    'saved list rename' => ['saved-lists.update', 'details'],
    'saved list delete' => ['saved-lists.destroy', 'details'],
    'saved list download' => ['saved-lists.export', 'export'],
    'saved list candidates' => ['saved-lists.rows.candidates', 'saved-lists'],
    'saved list search' => ['saved-lists.rows.search', 'search'],
    'saved list link' => ['saved-lists.rows.link', 'details'],
    'saved list add' => ['saved-lists.rows.add', 'details'],
    'saved list unlink' => ['saved-lists.rows.unlink', 'details'],
    'saved list row date' => ['saved-lists.rows.update', 'details'],
    'saved list row removal' => ['saved-lists.rows.destroy', 'details'],
    'martyrs list' => ['martyrs.index', 'search'],
    'martyr page' => ['martyrs.show', 'details'],
    'martyr create page' => ['martyrs.create', 'details'],
    'martyr save' => ['martyrs.store', 'details'],
    'martyr edit page' => ['martyrs.edit', 'details'],
    'martyr edit save' => ['martyrs.update', 'details'],
    'martyr update approve' => ['martyrs.updates.approve', 'details'],
    'martyr update reject' => ['martyrs.updates.reject', 'details'],
]);

it('no longer gives the data review export its own 10 a minute limit', function () {
    expect(Route::getRoutes()->getByName('admin.data-reviews.export')->gatherMiddleware())
        ->not->toContain('throttle:10,1');
});

it('answers 429 on the person edit form after 120 requests a minute', function () {
    Permission::findOrCreate('persons.update', 'web');
    $this->actingAs(tap(User::factory()->create())->givePermissionTo('persons.update'));

    // A missing person answers 404 cheaply; the limiter counts every request that reaches it.
    foreach (range(1, 120) as $ignored) {
        $this->get(route('persons.edit', 999999))->assertNotFound();
    }

    $this->get(route('persons.edit', 999999))->assertStatus(429);
    RateLimiter::clear('details');
});

it('answers 429 on the case study page after 120 requests a minute', function () {
    Permission::findOrCreate('case_studies.view', 'web');
    $this->actingAs(tap(User::factory()->create())->givePermissionTo('case_studies.view'));

    foreach (range(1, 120) as $ignored) {
        $this->get(route('case-studies.show', 999999))->assertStatus(404);
    }

    $this->get(route('case-studies.show', 999999))->assertStatus(429);
    RateLimiter::clear('details');
});
