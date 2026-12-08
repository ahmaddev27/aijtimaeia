<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditRowPresenter;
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

it('has no route that edits or deletes an audit entry, apart from the super admin wipe', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_contains($r->uri(), 'audit') && $r->getName() !== 'audit.wipe');

    expect($routes->flatMap(fn ($r) => $r->methods())->unique()->values()->all())->toBe(['GET', 'HEAD'])
        ->and(Route::getRoutes()->getByName('audit.wipe')->methods())->toBe(['DELETE']);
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

it('shows an export entry with Arabic values and no raw keys', function () {
    app(AuditLogger::class)->exported('report_disbursements', [], 3, [
        'type' => 'report_disbursements',
        'format' => 'xlsx',
        'columns' => ['governorate', 'count', 'amount', 'currency'],
    ]);

    test()->actingAs($this->viewer)->get(route('audit.index', ['log_name' => 'export']))
        ->assertInertia(function (Assert $page) {
            $page->where('entries.data.0.details', fn ($details) => collect($details)->contains('نوع التقرير: تقرير الصرف')
                && collect($details)->contains('الجدول: تقرير الصرف')
                && collect($details)->contains('الصيغة: Excel')
                && collect($details)->contains('الأعمدة: المحافظة، العدد، المبلغ، العملة')
                && ! str_contains(json_encode($details), 'report_disbursements')
                && ! str_contains(json_encode($details), 'xlsx'));
        });
});

it('writes the same Arabic export details to the audit Excel rows', function () {
    app(AuditLogger::class)->exported('report_disbursements', [], 3, [
        'type' => 'report_disbursements',
        'format' => 'pdf',
        'columns' => ['governorate', 'count'],
    ]);

    $cells = app(AuditRowPresenter::class)->forExport(Activity::query()->latest('id')->firstOrFail());

    expect($cells[5])->toContain('الجدول: تقرير الصرف')->toContain('الصيغة: PDF')->toContain('الأعمدة: المحافظة، العدد')
        ->not->toContain('report_disbursements');
});

it('shows the filters of an export entry by their Arabic names and no raw keys', function () {
    app(AuditLogger::class)->exported('report_disbursements', ['from' => '2026-01-01', 'to' => '2026-01-31'], 3, [
        'type' => 'report_disbursements',
        'format' => 'xlsx',
        'columns' => ['governorate', 'count'],
    ]);

    test()->actingAs($this->viewer)->get(route('audit.index', ['log_name' => 'export']))
        ->assertInertia(function (Assert $page) {
            $page->where('entries.data.0.details', fn ($details) => collect($details)->contains('الفلاتر المستخدمة: من تاريخ، إلى تاريخ')
                && collect($details)->contains('أطوال النصوص: إلى تاريخ: 10، من تاريخ: 10')
                && ! preg_match('/\b(from|to)\b/', json_encode($details)));
        });
});

it('writes the Arabic filter names to the audit Excel rows too', function () {
    app(AuditLogger::class)->exported('report_disbursements', ['from' => '2026-01-01', 'to' => '2026-01-31'], 3, [
        'type' => 'report_disbursements',
        'format' => 'xlsx',
        'columns' => ['governorate'],
    ]);

    $cells = app(AuditRowPresenter::class)->forExport(Activity::query()->latest('id')->firstOrFail());

    expect($cells[5])->toContain('الفلاتر المستخدمة: من تاريخ، إلى تاريخ')->toContain('أطوال النصوص: إلى تاريخ: 10، من تاريخ: 10')
        ->not->toMatch('/\b(from|to)\b/');
});
