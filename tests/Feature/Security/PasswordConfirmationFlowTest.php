<?php

use App\Http\Middleware\ResumeAfterPasswordConfirmation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

// Where Laravel's `password.confirm` still applies (the data copy downloads, the security page, the audit wipe), a
// confirmation that interrupts a call sends the user back to the page they came from. A session restored from the
// «تذكرني» cookie is not asked at all (tests/Feature/Auth/RememberMeTest.php).

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->seed(RolesAndPermissionsSeeder::class);
});
afterEach(fn () => FakeViteManifest::remove());

function flowCopyUser(): User
{
    return User::factory()->create()->givePermissionTo('data.export_full');
}

it('sends a page visit to the confirm page and back to the same address, with no notice', function () {
    $this->actingAs(flowCopyUser())->get(route('admin.data-copy.excel'))->assertRedirect(route('password.confirm'));

    expect(session('url.intended'))->toBe(route('admin.data-copy.excel'))
        ->and(session()->has(ResumeAfterPasswordConfirmation::INTERRUPTED))->toBeFalse();

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('admin.data-copy.excel'))
        ->assertSessionMissing('status');
});

it('lands a background download on the page it was made from, with a notice', function () {
    $this->actingAs(flowCopyUser())
        ->withHeaders(['Sec-Fetch-Dest' => 'empty', 'Referer' => route('admin.data-copy.index')])
        ->get(route('admin.data-copy.excel'))
        ->assertRedirect(route('password.confirm'));

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('admin.data-copy.index'))
        ->assertSessionHas('status', 'password-confirmed-resume');
});

it('answers a JSON call with 423 and where to confirm, and returns to the calling page', function () {
    $this->actingAs(flowCopyUser())
        ->withHeaders(['Referer' => route('admin.data-copy.index'), 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => '*/*'])
        ->get(route('admin.data-copy.excel'))
        ->assertStatus(423)
        ->assertJsonPath('confirm_url', route('password.confirm'));

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('admin.data-copy.index'))
        ->assertSessionHas('status', 'password-confirmed-resume');
});

it('wipes the audit log through the whole flow: confirm, back with the dialog flag, then one more DELETE', function () {
    $admin = AuthorizationHelpers::superAdmin();
    $now = now();
    DB::table('activity_log')->insert(array_fill(0, 3, [
        'log_name' => 'settings', 'description' => 'settings.updated', 'event' => 'updated', 'created_at' => $now, 'updated_at' => $now,
    ]));
    $before = Activity::query()->count();
    $wipe = fn () => $this->actingAs($admin)->from(route('audit.index'))
        ->delete(route('audit.wipe'), ['confirmation' => __('audit.wipe.word')]);

    $wipe()->assertRedirect(route('password.confirm'));
    expect(Activity::query()->count())->toBe($before);

    $this->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertRedirect(route('audit.index'))
        ->assertSessionHas('status', 'password-confirmed-wipe')
        ->assertSessionHas('resume_wipe', true);

    // The flag reaches the page once; the DELETE itself is not sent by the server.
    $this->get(route('audit.index'))->assertInertia(fn (Assert $page) => $page->where('flash.resumeWipe', true));
    expect(Activity::query()->count())->toBe($before);
    $this->get(route('audit.index'))->assertInertia(fn (Assert $page) => $page->where('flash.resumeWipe', false));

    $wipe()->assertRedirect(route('audit.index'))->assertSessionHas('status');

    expect(Activity::query()->count())->toBe(1)
        ->and(Activity::query()->first()->event)->toBe('wiped');
});

it('does not ask for the flag on a wipe that needed no confirmation', function () {
    $admin = AuthorizationHelpers::superAdmin();

    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('audit.wipe'), ['confirmation' => __('audit.wipe.word')])
        ->assertRedirect(route('audit.index'))
        ->assertSessionMissing('resume_wipe');
});
