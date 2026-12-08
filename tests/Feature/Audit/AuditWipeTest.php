<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\RoleName;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->seed(RolesAndPermissionsSeeder::class);
    RateLimiter::clear('audit-wipe');
});
afterEach(fn () => FakeViteManifest::remove());

/** @return array<string, int> */
function freshConfirmation(): array
{
    return ['auth.password_confirmed_at' => time()];
}

function seedEntries(int $count): void
{
    $now = now();
    $rows = array_fill(0, $count, [
        'log_name' => 'settings', 'description' => 'settings.updated', 'event' => 'updated', 'created_at' => $now, 'updated_at' => $now,
    ]);

    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('activity_log')->insert($chunk);
    }
}

function wipe(User $user, array $session = [], string $word = 'تفريغ')
{
    return test()->actingAs($user)->withSession($session)->delete(route('audit.wipe'), ['confirmation' => $word]);
}

it('lets the super admin wipe the log, leaving one entry with the actor and the count', function () {
    $admin = AuthorizationHelpers::superAdmin();
    seedEntries(7);
    $before = Activity::query()->count();

    wipe($admin, freshConfirmation())
        ->assertRedirect(route('audit.index'))
        ->assertSessionHas('status', __('audit.wipe.done', ['count' => $before]));

    $left = Activity::query()->get();
    expect($left)->toHaveCount(1)
        ->and($left[0]->log_name)->toBe(AuditLogName::AuditLog->value)
        ->and($left[0]->event)->toBe(AuditEvent::Wiped->value)
        ->and($left[0]->causer_id)->toBe($admin->id)
        ->and($left[0]->properties->get('rows'))->toBe($before);
});

it('removes every row across several chunks', function () {
    seedEntries(2300);

    wipe(AuthorizationHelpers::superAdmin(), freshConfirmation())->assertRedirect(route('audit.index'));

    expect(Activity::query()->count())->toBe(1)
        ->and(Activity::query()->first()->properties->get('rows'))->toBe(2300);
});

it('writes the wipe entry even when the activity log is switched off', function () {
    config(['activitylog.enabled' => false]);
    seedEntries(2);

    wipe(AuthorizationHelpers::superAdmin(), freshConfirmation());

    expect(Activity::query()->where('event', AuditEvent::Wiped->value)->count())->toBe(1);
});

it('records an empty log as a wipe of zero rows', function () {
    wipe(AuthorizationHelpers::superAdmin(), freshConfirmation());

    expect(Activity::query()->count())->toBe(1)
        ->and(Activity::query()->first()->properties->get('rows'))->toBe(0);
});

it('answers 403 to a system manager holding audit.view, and a plain user, and deletes nothing', function () {
    $manager = User::factory()->create()->assignRole(RoleName::SystemManager->value)->givePermissionTo('audit.view');
    $viewer = User::factory()->create()->givePermissionTo('audit.view');
    seedEntries(3);

    foreach ([$manager, $viewer, User::factory()->create()] as $user) {
        wipe($user, freshConfirmation())->assertForbidden();
    }

    expect(Activity::query()->count())->toBe(3);
});

it('sends a guest to the login page', function () {
    $this->delete(route('audit.wipe'), ['confirmation' => 'تفريغ'])->assertRedirect(route('login'));
});

it('asks for the password again and deletes nothing without a recent confirmation', function () {
    seedEntries(3);
    $admin = AuthorizationHelpers::superAdmin();

    wipe($admin)->assertRedirect(route('password.confirm'));
    wipe($admin, ['auth.password_confirmed_at' => time() - 3600])->assertRedirect(route('password.confirm'));

    expect(Activity::query()->count())->toBe(3);
});

it('refuses a missing or wrong confirmation word', function (string $word) {
    seedEntries(3);

    wipe(AuthorizationHelpers::superAdmin(), freshConfirmation(), $word)->assertSessionHasErrors('confirmation');

    expect(Activity::query()->count())->toBe(3);
})->with(['', 'حذف', 'تفريغ.', 'افراغ']);

it('limits the wipe to three a user an hour', function () {
    $admin = AuthorizationHelpers::superAdmin();

    foreach (range(1, 3) as $_) {
        wipe($admin, freshConfirmation())->assertRedirect(route('audit.index'));
    }

    wipe($admin, freshConfirmation())->assertStatus(429);
    wipe(AuthorizationHelpers::superAdmin(), freshConfirmation())->assertRedirect(route('audit.index'));
});

it('does not count a visit to the confirm page against the limit', function () {
    $admin = AuthorizationHelpers::superAdmin();

    foreach (range(1, 5) as $_) {
        wipe($admin)->assertRedirect(route('password.confirm'));
    }

    wipe($admin, freshConfirmation())->assertRedirect(route('audit.index'));
});

it('hands the wipe total to the super admin only', function () {
    seedEntries(4);
    $manager = User::factory()->create()->assignRole(RoleName::SystemManager->value)->givePermissionTo('audit.view');

    test()->actingAs(AuthorizationHelpers::superAdmin())->get(route('audit.index'))
        ->assertInertia(fn (Assert $page) => $page->where('wipe.total', 4));

    test()->actingAs($manager)->get(route('audit.index'))
        ->assertInertia(fn (Assert $page) => $page->where('wipe', null));
});

it('shows the wipe entry in readable Arabic on the screen', function () {
    app(AuditLogger::class)->event(AuditLogName::Settings, AuditEvent::Updated);
    $admin = AuthorizationHelpers::superAdmin();

    wipe($admin, freshConfirmation());

    test()->actingAs($admin)->get(route('audit.index'))->assertInertia(fn (Assert $page) => $page
        ->where('entries.data.0.event', 'تفريغ سجل التدقيق')
        ->where('entries.data.0.user', $admin->name)
        ->where('entries.data.0.details.0', fn (string $line): bool => str_starts_with($line, 'عدد الصفوف: ')));
});
