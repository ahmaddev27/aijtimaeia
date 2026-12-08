<?php

use App\Http\Middleware\ResumeAfterPasswordConfirmation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

// The «تذكرني» session confirms the password once, then never again; an action the confirmation interrupts leaves the
// user on the page they came from, with a notice (issue #218 and its follow-up).

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->seed(RolesAndPermissionsSeeder::class);
});
afterEach(fn () => FakeViteManifest::remove());

/** A user who logged in with «تذكرني», then a new browser session that holds only the remember cookie. */
function flowRestoredUser(string $permission = 'users.manage'): User
{
    $user = User::factory()->create(['username' => 'flow.test']);
    $user->givePermissionTo($permission);
    test()->post(route('login.store'), ['username' => 'flow.test', 'password' => 'password', 'remember' => '1']);

    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app()->forgetInstance('cookie');
    Auth::forgetGuards();

    $fresh = $user->fresh();
    test()->withCookie(Auth::guard()->getRecallerName(), $fresh->getAuthIdentifier().'|'.$fresh->getRememberToken().'|'.$fresh->getAuthPassword());

    return $fresh;
}

function flowConfirm(): void
{
    test()->post(route('password.confirm.store'), ['password' => 'password'])->assertSessionHasNoErrors();
}

it('asks a restored session once, then lets every sensitive route through', function () {
    flowRestoredUser();
    $this->get(route('dashboard'))->assertOk();

    $this->get(route('admin.users.index'))->assertRedirect(route('password.confirm'));
    flowConfirm();

    $this->get(route('admin.users.index'))->assertOk();
    $this->get(route('admin.users.index'))->assertOk();
    expect(session()->has('auth.remembered_unconfirmed'))->toBeFalse();
});

it('keeps the confirmation when a stale session write drops it', function () {
    flowRestoredUser();
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('admin.users.index'))->assertRedirect(route('password.confirm'));
    flowConfirm();

    // A request that started before the confirmation and ended after it writes the old payload back.
    session()->forget('auth.password_confirmed_at');

    $this->get(route('admin.users.index'))->assertOk();
});

it('does not lift the flag when a stale write drops it before the confirmation', function () {
    flowRestoredUser();
    $this->get(route('dashboard'))->assertOk();

    session()->forget('auth.remembered_unconfirmed');

    $this->get(route('admin.users.index'))->assertRedirect(route('password.confirm'));
});

it('sends a page visit to the confirm page and back to the same page', function () {
    flowRestoredUser();
    $this->get(route('dashboard'))->assertOk();

    $this->get(route('admin.users.index'))->assertRedirect(route('password.confirm'));

    expect(session('url.intended'))->toBe(route('admin.users.index'))
        ->and(session()->has(ResumeAfterPasswordConfirmation::INTERRUPTED))->toBeFalse();

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionMissing('status');
});

it('lands a background download on the page it was made from, with a notice', function () {
    flowRestoredUser();
    $this->get(route('dashboard'))->assertOk();

    $this->withHeaders(['Sec-Fetch-Dest' => 'empty', 'Referer' => route('dashboard')])
        ->get(route('admin.users.index'))
        ->assertRedirect(route('password.confirm'));

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('status', 'password-confirmed-resume');
});

it('answers a JSON call with 423 and where to confirm, and returns to the calling page', function () {
    $user = User::factory()->create()->givePermissionTo('users.manage');

    $this->actingAs($user)
        ->withSession(['auth.remembered_unconfirmed' => true])
        ->withHeaders(['Referer' => route('dashboard'), 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
        ->get(route('admin.users.index'))
        ->assertStatus(423)
        ->assertJsonPath('confirm_url', route('password.confirm'));

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('status', 'password-confirmed-resume');
});

it('keeps a POST that the confirmation interrupts on its page, not on a bare GET', function () {
    $user = User::factory()->create()->givePermissionTo('users.manage');

    $this->actingAs($user)
        ->withSession(['auth.remembered_unconfirmed' => true])
        ->from(route('admin.users.index'))
        ->post(route('admin.users.store'), [])
        ->assertRedirect(route('password.confirm'));

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('status', 'password-confirmed-resume');
});

it('wipes the audit log through the whole flow: the confirm step, the notice, then the repeated request', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $now = now();
    DB::table('activity_log')->insert(array_fill(0, 3, [
        'log_name' => 'settings', 'description' => 'settings.updated', 'event' => 'updated', 'created_at' => $now, 'updated_at' => $now,
    ]));
    $before = Activity::query()->count();
    $wipe = fn () => $this->actingAs($admin)->from(route('audit.index'))
        ->delete(route('audit.wipe'), ['confirmation' => __('audit.wipe.word')]);

    $wipe()->assertRedirect(route('password.confirm'));
    expect(Activity::query()->count())->toBeGreaterThanOrEqual($before);

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('audit.index'))
        ->assertSessionHas('status', 'password-confirmed-resume');

    $wipe()->assertRedirect(route('audit.index'))
        ->assertSessionHas('status');

    expect(Activity::query()->count())->toBe(1)
        ->and(Activity::query()->first()->event)->toBe('wiped');
});
