<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\RoleName;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks the super admin from the audit screen to the wipe and leaves a trace for the next reader', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = AuthorizationHelpers::superAdmin();
    $manager = User::factory()->create()->assignRole(RoleName::SystemManager->value)->givePermissionTo('audit.view');

    // Activity from a few real actions: the manager's own visit is not logged, so write entries through the app.
    $this->actingAs($admin)->post(route('roles.store'), ['name' => 'دور تجريبي للتفريغ'])->assertSessionHasNoErrors();
    $total = Activity::query()->count();
    expect($total)->toBeGreaterThan(0);

    $this->actingAs($admin)->get(route('audit.index'))
        ->assertInertia(fn (Assert $page) => $page->where('wipe.total', $total));

    // Asked before any step stores a confirmation in the session: the super admin is sent to confirm the password.
    $this->actingAs($admin)->delete(route('audit.wipe'), ['confirmation' => 'تفريغ'])->assertRedirect(route('password.confirm'));
    expect(Activity::query()->count())->toBe($total);

    // The manager sees the screen but neither the button's data nor the action.
    $this->actingAs($manager)->get(route('audit.index'))
        ->assertInertia(fn (Assert $page) => $page->where('wipe', null));
    $this->actingAs($manager)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('audit.wipe'), ['confirmation' => 'تفريغ'])->assertForbidden();
    expect(Activity::query()->count())->toBe($total);

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('audit.wipe'), ['confirmation' => 'تفريغ'])
        ->assertRedirect(route('audit.index'))
        ->assertSessionHas('status', "تم تفريغ سجل التدقيق: حُذف {$total} قيد.");

    $this->actingAs($manager)->get(route('audit.index'))->assertInertia(fn (Assert $page) => $page
        ->has('entries.data', 1)
        ->where('entries.data.0.event', AuditEvent::Wiped->label())
        ->where('entries.data.0.log', AuditLogName::AuditLog->label())
        ->where('entries.data.0.user', $admin->name));
});
