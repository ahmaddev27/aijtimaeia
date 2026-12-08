<?php

use App\Enums\RoleName;
use App\Models\Governorate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(AuthorizationHelpers::superAdmin());
    $this->staffRole = RoleName::GovernorateStaff->value;
    $this->governorateRequired = trans('users.validation.governorate_required');
});

afterEach(fn () => FakeViteManifest::remove());

describe('a governorate is required for the governorate staff role', function () {
    it('refuses the role to a user without a governorate, with the Arabic message', function () {
        $user = User::factory()->create(['governorate_id' => null]);

        $this->put(route('admin.users.access.update', $user), ['roles' => [$this->staffRole]])
            ->assertSessionHasErrors(['roles' => $this->governorateRequired]);

        expect($user->fresh()->hasRole($this->staffRole))->toBeFalse();
    });

    it('gives the role to a user who has a governorate', function () {
        $user = User::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);

        $this->put(route('admin.users.access.update', $user), ['roles' => [$this->staffRole]])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->hasRole($this->staffRole))->toBeTrue();
    });

    it('keeps the governorate of a holder from being cleared', function () {
        $governorate = Governorate::factory()->create();
        $holder = User::factory()->create(['governorate_id' => $governorate->id])->assignRole($this->staffRole);

        $this->put(route('admin.users.update', $holder), ['name' => $holder->name, 'username' => $holder->username, 'governorate_id' => null])
            ->assertSessionHasErrors(['governorate_id' => $this->governorateRequired]);

        expect($holder->fresh()->governorate_id)->toBe($governorate->id);
    });

    it('lets a holder move to another governorate', function () {
        $holder = User::factory()->create(['governorate_id' => Governorate::factory()->create()->id])->assignRole($this->staffRole);
        $other = Governorate::factory()->create();

        $this->put(route('admin.users.update', $holder), ['name' => $holder->name, 'username' => $holder->username, 'governorate_id' => $other->id])
            ->assertSessionHasNoErrors();

        expect($holder->fresh()->governorate_id)->toBe($other->id);
    });

    it('still lets the governorate of a user without the role be cleared', function () {
        $user = User::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);

        $this->put(route('admin.users.update', $user), ['name' => $user->name, 'username' => $user->username, 'governorate_id' => null])
            ->assertSessionHasNoErrors();

        expect($user->fresh()->governorate_id)->toBeNull();
    });
});

describe('the role and governorate filters of the users list', function () {
    it('lists only the holders of the role in the chosen governorate', function () {
        $own = Governorate::factory()->create();
        $other = Governorate::factory()->create();
        $holder = User::factory()->create(['governorate_id' => $own->id])->assignRole($this->staffRole);
        User::factory()->create(['governorate_id' => $other->id])->assignRole($this->staffRole);
        User::factory()->create(['governorate_id' => $own->id]);

        $this->get(route('admin.users.index', ['role' => $this->staffRole, 'governorate_id' => $own->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('users.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$holder->id]));
    });

    it('lists every holder of the role when no governorate is chosen', function () {
        $first = User::factory()->create(['governorate_id' => Governorate::factory()->create()->id])->assignRole($this->staffRole);
        $second = User::factory()->create(['governorate_id' => Governorate::factory()->create()->id])->assignRole($this->staffRole);

        $this->get(route('admin.users.index', ['role' => $this->staffRole]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('users.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect([$first->id, $second->id])->sort()->values()->all()));
    });

    it('rejects an unknown role or governorate in the filters', function () {
        $this->get(route('admin.users.index', ['role' => 'no_such_role', 'governorate_id' => 999999]))
            ->assertSessionHasErrors(['role', 'governorate_id']);
    });
});
