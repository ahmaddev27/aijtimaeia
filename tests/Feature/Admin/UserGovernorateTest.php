<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\Governorate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function userManager(): User
{
    Permission::findOrCreate('users.manage', 'web');

    return User::factory()->create()->givePermissionTo('users.manage');
}

function userUpdates(User $user): Collection
{
    return Activity::query()
        ->where('log_name', AuditLogName::User->value)
        ->where('event', AuditEvent::Updated->value)
        ->where('subject_id', $user->id)
        ->get();
}

it('creates a user with a governorate', function () {
    $governorate = Governorate::factory()->create();

    $this->actingAs(userManager())
        ->post(route('admin.users.store'), ['name' => 'أمل تجريبية', 'username' => 'gov.create.fake', 'governorate_id' => $governorate->id])
        ->assertSessionHasNoErrors();

    expect(User::where('username', 'gov.create.fake')->firstOrFail()->governorate_id)->toBe($governorate->id);
});

it('creates a user without a governorate when the field is left out or empty', function () {
    $actor = userManager();

    $this->actingAs($actor)->post(route('admin.users.store'), ['name' => 'أ', 'username' => 'gov.none.fake'])->assertSessionHasNoErrors();
    $this->actingAs($actor)->post(route('admin.users.store'), ['name' => 'ب', 'username' => 'gov.empty.fake', 'governorate_id' => ''])->assertSessionHasNoErrors();

    expect(User::where('username', 'gov.none.fake')->firstOrFail()->governorate_id)->toBeNull()
        ->and(User::where('username', 'gov.empty.fake')->firstOrFail()->governorate_id)->toBeNull();
});

it('sets, changes and clears the governorate of a user', function () {
    $first = Governorate::factory()->create();
    $second = Governorate::factory()->create();
    $target = User::factory()->create(['username' => 'gov.edit.fake']);
    $payload = fn (mixed $governorate) => ['name' => $target->name, 'username' => 'gov.edit.fake', 'governorate_id' => $governorate];

    $this->actingAs(userManager())->put(route('admin.users.update', $target), $payload($first->id))->assertSessionHasNoErrors();
    expect($target->fresh()->governorate_id)->toBe($first->id);

    $this->put(route('admin.users.update', $target), $payload((string) $second->id))->assertSessionHasNoErrors();
    expect($target->fresh()->governorate_id)->toBe($second->id);

    $this->put(route('admin.users.update', $target), $payload(null))->assertSessionHasNoErrors();
    expect($target->fresh()->governorate_id)->toBeNull();
});

it('keeps the governorate when the request does not carry the field', function () {
    $governorate = Governorate::factory()->create();
    $target = User::factory()->create(['username' => 'gov.keep.fake', 'governorate_id' => $governorate->id]);

    $this->actingAs(userManager())
        ->put(route('admin.users.update', $target), ['name' => 'اسم جديد', 'username' => 'gov.keep.fake'])
        ->assertSessionHasNoErrors();

    expect($target->fresh()->governorate_id)->toBe($governorate->id)->and($target->fresh()->name)->toBe('اسم جديد');
});

it('rejects an unknown or malformed governorate with an Arabic message', function (mixed $value) {
    $target = User::factory()->create(['username' => 'gov.bad.fake']);

    $this->actingAs(userManager())
        ->putJson(route('admin.users.update', $target), ['name' => 'س', 'username' => 'gov.bad.fake', 'governorate_id' => $value])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('governorate_id');

    expect($target->fresh()->governorate_id)->toBeNull();
})->with([999999, 'abc', [[1]]]);

it('rejects an unknown governorate on create too', function () {
    $this->actingAs(userManager())
        ->postJson(route('admin.users.store'), ['name' => 'س', 'username' => 'gov.bad.create', 'governorate_id' => 999999])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('governorate_id');

    expect(User::where('username', 'gov.bad.create')->exists())->toBeFalse();
});

it('audits a governorate change by field name, without the governorate id or any name', function () {
    $governorate = Governorate::factory()->create();
    $target = User::factory()->create(['username' => 'gov.audit.fake']);

    $this->actingAs(userManager())
        ->put(route('admin.users.update', $target), ['name' => $target->name, 'username' => 'gov.audit.fake', 'governorate_id' => $governorate->id]);

    $entry = userUpdates($target)->sole();
    expect($entry->properties->all())->toBe(['fields' => ['governorate_id']])
        ->and(json_encode($entry->properties))->not->toContain($target->name);
});

it('writes no audit entry when the governorate did not change', function () {
    $governorate = Governorate::factory()->create();
    $target = User::factory()->create(['username' => 'gov.same.fake', 'governorate_id' => $governorate->id]);

    $this->actingAs(userManager())
        ->put(route('admin.users.update', $target), ['name' => $target->name, 'username' => 'gov.same.fake', 'governorate_id' => $governorate->id]);

    expect(userUpdates($target))->toHaveCount(0);
});

it('answers 403 to a user without users.manage', function () {
    $governorate = Governorate::factory()->create();
    $target = User::factory()->create(['username' => 'gov.deny.fake']);

    $this->actingAs(User::factory()->create())
        ->put(route('admin.users.update', $target), ['name' => 'س', 'username' => 'gov.deny.fake', 'governorate_id' => $governorate->id])
        ->assertForbidden();

    expect($target->fresh()->governorate_id)->toBeNull();
});

it('sends the governorate options and each user governorate to the list and the user page', function () {
    $governorate = Governorate::factory()->create();
    $target = User::factory()->create(['governorate_id' => $governorate->id]);
    $this->actingAs(userManager());

    $this->get(route('admin.users.index'))->assertInertia(fn (Assert $page) => $page
        ->where('governorates', fn ($options) => collect($options)->contains(fn ($o) => $o['id'] === $governorate->id && $o['name'] === $governorate->name))
        ->where('users.data', fn ($rows) => collect($rows)->firstWhere('id', $target->id)['governorate_id'] === $governorate->id));

    $this->get(route('admin.users.show', $target))->assertInertia(fn (Assert $page) => $page
        ->where('governorates', fn ($options) => collect($options)->contains(fn ($o) => $o['id'] === $governorate->id))
        ->where('user.governorate_id', $governorate->id));
});

it('rejects an inactive governorate on create and on update', function () {
    $inactive = Governorate::factory()->create(['is_active' => false]);
    $target = User::factory()->create(['username' => 'gov.inactive.fake']);

    $this->actingAs(userManager())
        ->postJson(route('admin.users.store'), ['name' => 'س', 'username' => 'gov.inactive.new', 'governorate_id' => $inactive->id])
        ->assertJsonValidationErrors('governorate_id');
    $this->actingAs(userManager())
        ->putJson(route('admin.users.update', $target), ['name' => 'س', 'username' => 'gov.inactive.fake', 'governorate_id' => $inactive->id])
        ->assertJsonValidationErrors('governorate_id');

    expect(User::where('username', 'gov.inactive.new')->exists())->toBeFalse()
        ->and($target->fresh()->governorate_id)->toBeNull();
});
