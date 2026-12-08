<?php

use App\Enums\AccountType;
use App\Models\Governorate;
use App\Models\MemberRequest;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

it('walks a governorate account from its creation by the admin to its portal, keeping everything else closed', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $own = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $mine = MemberRequest::factory()->create(['governorate_id' => $own->id]);
    $foreign = MemberRequest::factory()->create(['governorate_id' => $other->id]);

    // The admin opens the one account of the governorate and gets its one-time password.
    $this->actingAs(AuthorizationHelpers::superAdmin())
        ->post(route('admin.governorate-accounts.store'), ['name' => 'حساب تجريبي', 'username' => 'flow.gov', 'governorate_id' => $own->id])
        ->assertSessionHasNoErrors();
    $password = session('generated_password');
    $account = User::query()->where('username', 'flow.gov')->firstOrFail();
    expect($account->account_type)->toBe(AccountType::Governorate)->and($account->must_change_password)->toBeTrue();

    // A second account for the same governorate is refused.
    $this->post(route('admin.governorate-accounts.store'), ['name' => 'ثانٍ', 'username' => 'flow.gov2', 'governorate_id' => $own->id])
        ->assertSessionHasErrors('governorate_id');

    // The account signs in on a new session and must change the one-time password before anything else.
    $this->flushSession();
    $this->app['auth']->forgetGuards();
    $this->post(route('login.store'), ['username' => 'flow.gov', 'password' => $password]);
    $this->assertAuthenticatedAs($account);
    $this->get(route('governorate.member-requests.index'))->assertRedirect(route('profile.edit'));
    $this->put(route('user-password.update'), ['current_password' => $password, 'password' => 'Fl0w-Fake-Pass-77', 'password_confirmation' => 'Fl0w-Fake-Pass-77'])
        ->assertSessionHasNoErrors();

    // The portal shows its own governorate only.
    $this->get(route('governorate.member-requests.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('requests.total', 1)->where('requests.data.0.id', $mine->id));
    $this->get(route('governorate.member-requests.show', $mine))->assertOk();
    $this->get(route('governorate.member-requests.show', $foreign))->assertNotFound();

    // Every page of the main panel sends it back to the portal, and the admin screens too.
    $portal = route('governorate.member-requests.index');
    $this->get(route('dashboard'))->assertRedirect($portal);
    $this->get(route('admin.users.index'))->assertRedirect($portal);
    $this->get(route('admin.intake-tickets.index'))->assertRedirect($portal);
    $this->get(route('external-cases.index'))->assertRedirect($portal);
    $this->get(route('admin.governorate-accounts.index'))->assertRedirect($portal);
});
