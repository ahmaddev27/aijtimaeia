<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->viewer = User::factory()->create()->givePermissionTo('audit.view');
});

it('answers 403 without audit.view and 200 with it', function () {
    test()->actingAs(User::factory()->create())->get(route('audit.index'))->assertForbidden();
    test()->actingAs(User::factory()->create())->get(route('audit.export'))->assertForbidden();
    test()->actingAs($this->viewer)->get(route('audit.index'))->assertOk();
});

it('has no route that edits or deletes an audit entry', function () {
    $routes = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'audit'));

    expect($routes->flatMap(fn ($r) => $r->methods())->unique()->values()->all())->toBe(['GET', 'HEAD']);
});

it('lists only the entries that match the filters and the period', function () {
    $subject = User::factory()->create();
    app(AuditLogger::class)->event(AuditLogName::User, AuditEvent::Deactivated, $subject);
    app(AuditLogger::class)->event(AuditLogName::Settings, AuditEvent::Updated);
    Activity::query()->where('log_name', 'settings')->update(['created_at' => now()->subDays(30)]);

    test()->actingAs($this->viewer)->get(route('audit.index', ['log_name' => 'user']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/audit/index')
            ->has('entries.data', 1)
            ->where('entries.data.0.event', 'تعطيل')
            ->where('filters.log_name', 'user'));

    test()->actingAs($this->viewer)->get(route('audit.index'))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 1));
});

it('shows the diff of an update', function () {
    app(AuditLogger::class)->updated(AuditLogName::User, User::factory()->create(), ['name' => 'قديم'], ['name' => 'جديد']);

    test()->actingAs($this->viewer)->get(route('audit.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('entries.data.0.changes.0', ['field' => 'الاسم', 'old' => 'قديم', 'new' => 'جديد']));
});

it('rejects an invalid filter', function () {
    test()->actingAs($this->viewer)->get(route('audit.index', ['event' => 'nope', 'from' => '2026-02-01', 'to' => '2026-01-01']))
        ->assertSessionHasErrors(['event', 'to']);
});
