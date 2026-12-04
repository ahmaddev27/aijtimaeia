<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\Person;
use App\Models\User;
use App\Services\Audit\AuditRowPresenter;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function flagEditor(string ...$permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

it('adds a person with both list flags', function () {
    $nationalId = FakeNationalId::withChecksum();

    $this->actingAs(flagEditor('persons.create'))
        ->post(route('persons.store'), ['full_name' => 'اسم اختبار', 'national_id' => $nationalId, 'is_leadership' => '1', 'in_allowance_list' => '1'])
        ->assertRedirect();

    $person = Person::query()->where('national_id', $nationalId)->firstOrFail();

    expect($person->is_leadership)->toBeTrue()->and($person->in_allowance_list)->toBeTrue();
});

it('sets and clears the flags on edit, with one audit entry and a data version bump', function () {
    $person = Person::factory()->create(['is_leadership' => false, 'in_allowance_list' => true]);
    $editor = flagEditor('persons.update');
    $before = DataVersion::current();

    $this->actingAs($editor)->put(route('persons.update', $person), ['is_leadership' => '1', 'in_allowance_list' => '0'])->assertRedirect();

    $person->refresh();
    $entry = Activity::query()->where('log_name', AuditLogName::Person->value)->where('event', AuditEvent::Updated->value)->where('subject_id', $person->id)->firstOrFail();
    $changes = app(AuditRowPresenter::class)->forScreen($entry)['changes'];

    expect($person->is_leadership)->toBeTrue()
        ->and($person->in_allowance_list)->toBeFalse()
        ->and(DataVersion::current())->toBeGreaterThan($before)
        ->and($changes)->toContain(['field' => 'هيئة القيادة', 'old' => 'لا', 'new' => 'نعم'])
        ->and($changes)->toContain(['field' => 'كشف النثرية', 'old' => 'نعم', 'new' => 'لا']);
});

it('leaves the flags alone when the edit does not send them', function () {
    $person = Person::factory()->create(['is_leadership' => true, 'in_allowance_list' => true]);

    $this->actingAs(flagEditor('persons.update'))->put(route('persons.update', $person), ['address' => 'عنوان جديد'])->assertRedirect();

    expect($person->refresh()->is_leadership)->toBeTrue()->and($person->in_allowance_list)->toBeTrue();
});

it('rejects a flag that is not a boolean', function () {
    $person = Person::factory()->create();

    $this->actingAs(flagEditor('persons.update'))
        ->putJson(route('persons.update', $person), ['is_leadership' => 'maybe'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('is_leadership');
});

it('starts the edit form from the stored flags', function () {
    $person = Person::factory()->create(['is_leadership' => true, 'in_allowance_list' => false]);

    $this->actingAs(flagEditor('persons.update'))->get(route('persons.edit', $person))
        ->assertInertia(fn (Assert $page) => $page->where('person.is_leadership', true)->where('person.in_allowance_list', false));
});
