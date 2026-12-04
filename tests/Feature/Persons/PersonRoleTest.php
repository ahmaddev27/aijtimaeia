<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\RoleSource;
use App\Models\Committee;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\User;
use App\Services\Audit\AuditRowPresenter;
use App\Services\Import\RoleBuilder;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function roleEditor(string ...$permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

/** @return list<int> the ids of the people the committee filter finds */
function committeeMembers(User $viewer, Committee $committee): array
{
    $page = test()->actingAs($viewer)->get(route('persons.index', ['committee_id' => $committee->id]))->assertOk()->viewData('page');

    return array_column($page['props']['results']['data'], 'id');
}

function roleLog(Person $person): ?Activity
{
    return Activity::query()
        ->where('log_name', AuditLogName::Person->value)
        ->where('subject_id', $person->getKey())
        ->where('event', AuditEvent::Updated->value)
        ->latest('id')
        ->first();
}

it('adds a manual role, normalises its title and bumps the data version', function () {
    $person = Person::factory()->create();
    $committee = Committee::factory()->create();
    $before = DataVersion::current();

    $this->actingAs(roleEditor('persons.update'))
        ->post(route('persons.roles.store', $person), ['title' => '  أمين   السرّ ', 'committee_id' => $committee->id])
        ->assertRedirect();

    $role = PersonRole::query()->where('person_id', $person->id)->firstOrFail();

    expect($role->source)->toBe(RoleSource::Manual)
        ->and($role->title)->toBe('أمين السر')
        ->and($role->title_normalized)->toBe(RoleBuilder::normalizeTitle('أمين السر'))
        ->and($role->committee_id)->toBe($committee->id)
        ->and(DataVersion::current())->toBeGreaterThan($before);
});

it('adds a role without a committee', function () {
    $person = Person::factory()->create();

    $this->actingAs(roleEditor('persons.update'))
        ->post(route('persons.roles.store', $person), ['title' => 'مسؤول', 'committee_id' => null])
        ->assertRedirect();

    expect(PersonRole::query()->where('person_id', $person->id)->value('committee_id'))->toBeNull();
});

it('answers 403 to add and delete without persons.update', function () {
    $person = Person::factory()->create();
    $role = PersonRole::factory()->create(['person_id' => $person->id]);
    $viewer = roleEditor('persons.view');

    $this->actingAs($viewer)->post(route('persons.roles.store', $person), ['title' => 'مسؤول'])->assertForbidden();
    $this->actingAs($viewer)->delete(route('persons.roles.destroy', [$person, $role]))->assertForbidden();

    expect(PersonRole::query()->count())->toBe(1);
});

it('rejects a missing, blank or too long title with an Arabic message', function (mixed $title) {
    $person = Person::factory()->create();

    $this->actingAs(roleEditor('persons.update'))
        ->postJson(route('persons.roles.store', $person), ['title' => $title])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('title');

    expect(PersonRole::query()->count())->toBe(0);
})->with([[null], ['   '], [str_repeat('أ', 191)]]);

it('rejects a committee that is inactive or does not exist', function () {
    $person = Person::factory()->create();
    $inactive = Committee::factory()->create(['is_active' => false]);
    $editor = roleEditor('persons.update');

    foreach ([$inactive->id, 999999] as $committeeId) {
        $this->actingAs($editor)
            ->postJson(route('persons.roles.store', $person), ['title' => 'مسؤول', 'committee_id' => $committeeId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('committee_id');
    }
});

it('rejects the same manual role twice, also when only the spelling differs', function () {
    $person = Person::factory()->create();
    $committee = Committee::factory()->create();
    $editor = roleEditor('persons.update');
    $this->actingAs($editor)->post(route('persons.roles.store', $person), ['title' => 'أمين سر', 'committee_id' => $committee->id]);

    $this->actingAs($editor)
        ->postJson(route('persons.roles.store', $person), ['title' => 'امين  سر', 'committee_id' => $committee->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title' => __('persons.roles.duplicate')]);

    expect(PersonRole::query()->where('person_id', $person->id)->count())->toBe(1);
});

it('allows the same title under another committee, in another source or for another person', function () {
    $person = Person::factory()->create();
    [$first, $second] = Committee::factory()->count(2)->create();
    PersonRole::factory()->create(['person_id' => $person->id, 'source' => RoleSource::Main, 'title' => 'أمين سر', 'title_normalized' => 'امين سر', 'committee_id' => $first->id]);
    $editor = roleEditor('persons.update');

    $this->actingAs($editor)->post(route('persons.roles.store', $person), ['title' => 'أمين سر', 'committee_id' => $first->id])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($editor)->post(route('persons.roles.store', $person), ['title' => 'أمين سر', 'committee_id' => $second->id])->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($editor)->post(route('persons.roles.store', Person::factory()->create()), ['title' => 'أمين سر', 'committee_id' => $first->id])->assertSessionHasNoErrors();

    expect(PersonRole::query()->count())->toBe(4);
});

it('answers 404 for a deleted person or an unknown person', function () {
    $deleted = Person::factory()->create();
    $deleted->delete();
    $editor = roleEditor('persons.update');

    $this->actingAs($editor)->post(route('persons.roles.store', $deleted), ['title' => 'مسؤول'])->assertNotFound();
    $this->actingAs($editor)->post(route('persons.roles.store', 999999), ['title' => 'مسؤول'])->assertNotFound();
});

it('deletes an imported role as well as a manual one and refuses another person\'s role', function () {
    $person = Person::factory()->create();
    $imported = PersonRole::factory()->create(['person_id' => $person->id, 'source' => RoleSource::Leadership]);
    $manual = PersonRole::factory()->create(['person_id' => $person->id, 'source' => RoleSource::Manual]);
    $foreign = PersonRole::factory()->create();
    $editor = roleEditor('persons.update');

    $this->actingAs($editor)->delete(route('persons.roles.destroy', [$person, $foreign]))->assertNotFound();
    $this->actingAs($editor)->delete(route('persons.roles.destroy', [$person, $imported]))->assertRedirect();
    $this->actingAs($editor)->delete(route('persons.roles.destroy', [$person, $manual]))->assertRedirect();

    expect(PersonRole::query()->pluck('id')->all())->toBe([$foreign->id]);
});

it('writes an audit entry with Arabic labels and values for an add and a delete', function () {
    $person = Person::factory()->create();
    $committee = Committee::factory()->create(['name' => 'لجنة اختبار']);
    $editor = roleEditor('persons.update');

    $this->actingAs($editor)->post(route('persons.roles.store', $person), ['title' => 'مسؤول', 'committee_id' => $committee->id]);
    $added = app(AuditRowPresenter::class)->forScreen(roleLog($person));

    $role = PersonRole::query()->where('person_id', $person->id)->firstOrFail();
    $this->actingAs($editor)->delete(route('persons.roles.destroy', [$person, $role]));
    $removed = app(AuditRowPresenter::class)->forScreen(roleLog($person));

    expect($added['changes'])->toContain(['field' => 'المسمى التنظيمي', 'old' => '—', 'new' => 'مسؤول'])
        ->and($added['changes'])->toContain(['field' => 'لجنة الدور التنظيمي', 'old' => '—', 'new' => 'لجنة اختبار'])
        ->and($added['changes'])->toContain(['field' => 'مصدر الدور التنظيمي', 'old' => '—', 'new' => 'يدوي'])
        ->and($removed['changes'])->toContain(['field' => 'المسمى التنظيمي', 'old' => 'مسؤول', 'new' => '—'])
        ->and(Activity::query()->where('subject_id', $person->id)->where('event', AuditEvent::Updated->value)->count())->toBe(2);
});

it('makes the person appear in the committee filter after an add and vanish after a delete', function () {
    $person = Person::factory()->create();
    $committee = Committee::factory()->create();
    $editor = roleEditor('persons.update', 'persons.view');

    expect(committeeMembers($editor, $committee))->toBe([]);

    $this->actingAs($editor)->post(route('persons.roles.store', $person), ['title' => 'عضو', 'committee_id' => $committee->id]);
    expect(committeeMembers($editor, $committee))->toBe([$person->id]);

    $role = PersonRole::query()->where('person_id', $person->id)->firstOrFail();
    $this->actingAs($editor)->delete(route('persons.roles.destroy', [$person, $role]));
    expect(committeeMembers($editor, $committee))->toBe([]);
});

it('offers only the active committees to the person page', function () {
    $person = Person::factory()->create();
    $active = Committee::factory()->create();
    Committee::factory()->create(['is_active' => false]);

    $this->actingAs(roleEditor('persons.view', 'persons.update'))->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->component('persons/show')->where('committees', [['id' => $active->id, 'name' => $active->name]]));
    $this->actingAs(roleEditor('persons.view'))->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->where('committees', []));
});
