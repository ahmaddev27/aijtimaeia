<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MemberRequestStatus;
use App\Enums\PersonSource;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\PersonService;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function writer(string ...$permissions): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

function personLog(Person $person, string $event): ?Activity
{
    return Activity::query()
        ->where('log_name', AuditLogName::Person->value)
        ->where('subject_id', $person->getKey())
        ->where('event', $event)
        ->first();
}

it('adds a person by hand with source manual, an audit entry and a data version bump', function () {
    $nationalId = FakeNationalId::withChecksum();
    $before = DataVersion::current();

    $this->actingAs(writer('persons.create'))
        ->post(route('persons.store'), ['full_name' => '  أحمد   سالم  ', 'national_id' => $nationalId, 'phone_primary' => '0599000000', 'gender' => 'male']) // @fake-pii
        ->assertRedirect();

    $person = Person::query()->where('national_id', $nationalId)->firstOrFail();

    expect($person->source)->toBe(PersonSource::Manual)
        ->and($person->full_name)->toBe('أحمد سالم')
        ->and($person->id_status->value)->toBe('valid')
        ->and($person->phone_primary)->toBe('0599000000') // @fake-pii
        ->and($person->search_name)->not->toBe('')
        ->and(personLog($person, AuditEvent::Created->value))->not->toBeNull()
        ->and(DataVersion::current())->toBeGreaterThan($before);
});

it('adds a person without an id as id status missing', function () {
    $this->actingAs(writer('persons.create'))->post(route('persons.store'), ['full_name' => 'سلمى خالد'])->assertRedirect();

    expect(Person::query()->where('full_name', 'سلمى خالد')->firstOrFail()->id_status->value)->toBe('missing');
});

it('shows a new person in the search at once, even after an earlier search was cached', function () {
    $nationalId = FakeNationalId::withChecksum();
    $user = writer('persons.create', 'persons.view');
    $this->actingAs($user)->get(route('persons.index', ['q' => $nationalId]))->assertOk();

    $this->actingAs($user)->post(route('persons.store'), ['full_name' => 'نور حسن', 'national_id' => $nationalId])->assertRedirect();

    $this->actingAs($user)->get(route('persons.index', ['q' => $nationalId]))
        ->assertInertia(fn (Assert $page) => $page->where('results.total', 1));
});

it('rejects a duplicate id on create with an Arabic 422', function () {
    $existing = Person::factory()->create();

    $this->actingAs(writer('persons.create'))
        ->postJson(route('persons.store'), ['full_name' => 'اسم جديد', 'national_id' => $existing->national_id])
        ->assertUnprocessable()
        ->assertJsonPath('errors.national_id.0', __('person_update.national_id_taken'));
});

it('rejects an invalid id, a future birth date and a missing name on create', function () {
    $this->actingAs(writer('persons.create'))
        ->postJson(route('persons.store'), ['national_id' => '123', 'birth_date' => '2999-01-01'])
        ->assertJsonValidationErrors(['full_name', 'birth_date']);

    $this->actingAs(writer('persons.create'))
        ->postJson(route('persons.store'), ['full_name' => 'اسم', 'national_id' => '123456789'])
        ->assertJsonPath('errors.national_id.0', __('person_update.national_id_invalid'));
});

it('stores an XSS name as text and keeps it inside the page data of the response', function () {
    $payload = '<script>alert(1)</script>';
    $user = writer('persons.create', 'persons.view');

    $this->actingAs($user)->post(route('persons.store'), ['full_name' => $payload])->assertRedirect();

    $person = Person::query()->firstOrFail();
    expect($person->full_name)->toBe($payload);

    $html = $this->actingAs($user)->get(route('persons.show', $person))->assertOk()->getContent();
    // Inertia 3 prints the page as JSON inside <script type="application/json">: every "<" and ">" must be
    // a unicode escape, or the name could close that element and start a script of its own.
    expect($html)->not->toContain($payload)
        ->and($html)->not->toContain('<script>alert')
        ->and($html)->toContain('\u003Cscript\u003Ealert(1)\u003C\/script\u003E');
});

it('edits a person and logs only the changed fields with old and new values', function () {
    $person = Person::factory()->create(['full_name' => 'خالد يوسف', 'address' => 'حي قديم']);

    $this->actingAs(writer('persons.update'))
        ->put(route('persons.update', $person), ['full_name' => 'خالد يوسف', 'address' => 'حي جديد', 'birth_date' => '1990-05-17', 'marital_status' => 'married'])
        ->assertRedirect(route('persons.show', $person));

    $changes = personLog($person, AuditEvent::Updated->value)->attribute_changes;

    expect($changes->get('old'))->toHaveKey('address', 'حي قديم')->not->toHaveKey('full_name')
        ->and($changes->get('attributes'))->toMatchArray(['address' => 'حي جديد', 'marital_status' => 'married'])
        ->and($person->fresh()->birth_date->format('Y-m-d'))->toBe('1990-05-17');
});

it('shows an edit in the history tab with both values', function () {
    $person = Person::factory()->create(['address' => 'عنوان قديم']);
    $user = writer('persons.update', 'persons.view');

    $this->actingAs($user)->put(route('persons.update', $person), ['address' => 'عنوان جديد'])->assertRedirect();

    $this->actingAs($user)->get(route('persons.show', $person))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps('history', fn (Assert $p) => $p
            ->where('history.data.0.changes.0.old', 'عنوان قديم')
            ->where('history.data.0.changes.0.new', 'عنوان جديد')));
});

it('recomputes search_name when the name is edited through the service', function () {
    $person = Person::factory()->create(['full_name' => 'اسم أول']);

    $this->actingAs(writer('persons.update'))->put(route('persons.update', $person), ['full_name' => 'إبراهيم محمود'])->assertRedirect();

    expect($person->fresh()->search_name)->toBe(ArabicNormalizer::forSearch('إبراهيم محمود'));
});

it('rejects an edit that takes the id of another person, a deleted one included', function () {
    $mine = Person::factory()->create();
    $other = Person::factory()->create();
    $gone = Person::factory()->create();
    $gone->delete();

    foreach ([$other, $gone] as $holder) {
        $this->actingAs(writer('persons.update'))
            ->putJson(route('persons.update', $mine), ['national_id' => $holder->national_id])
            ->assertUnprocessable()
            ->assertJsonPath('errors.national_id.0', __('person_update.national_id_taken'));
    }
});

it('keeps the person unchanged and the version still when nothing changed', function () {
    $person = Person::factory()->create(['address' => 'حي واحد']);
    $before = DataVersion::current();

    $this->actingAs(writer('persons.update'))->put(route('persons.update', $person), ['address' => 'حي واحد'])->assertRedirect();

    expect(personLog($person, AuditEvent::Updated->value))->toBeNull()->and(DataVersion::current())->toBe($before);
});

it('answers 404 when editing a soft-deleted person', function () {
    $person = Person::factory()->create();
    $person->delete();

    $this->actingAs(writer('persons.update'))->putJson(route('persons.update', $person->id), ['address' => 'س'])->assertNotFound();
});

it('answers 403 to create, update and delete without their permission', function () {
    $person = Person::factory()->create();
    $user = writer('persons.view');

    $this->actingAs($user)->postJson(route('persons.store'), ['full_name' => 'اسم'])->assertForbidden();
    $this->actingAs($user)->putJson(route('persons.update', $person), ['address' => 'س'])->assertForbidden();
    $this->actingAs($user)->deleteJson(route('persons.destroy', $person))->assertForbidden();
    $this->actingAs($user)->postJson(route('persons.restore', $person))->assertForbidden();

    expect(Person::query()->count())->toBe(1)->and($person->fresh()->address)->toBe($person->address);
});

it('soft-deletes a person with an audit entry and a version bump', function () {
    $person = Person::factory()->create();
    $before = DataVersion::current();

    $this->actingAs(writer('persons.delete'))->delete(route('persons.destroy', $person))->assertRedirect(route('persons.index'));

    expect(Person::query()->find($person->id))->toBeNull()
        ->and(Person::withTrashed()->find($person->id))->not->toBeNull()
        ->and(personLog($person, AuditEvent::Deleted->value))->not->toBeNull()
        ->and(DataVersion::current())->toBeGreaterThan($before);
});

it('refuses to delete a person who has a live case study', function () {
    $person = Person::factory()->create();
    CaseStudy::factory()->create(['person_id' => $person->id]);
    $before = DataVersion::current();

    $this->actingAs(writer('persons.delete'))->deleteJson(route('persons.destroy', $person))
        ->assertUnprocessable()
        ->assertJsonPath('errors.person.0', __('person_update.delete_has_case_study'));

    expect($person->fresh())->not->toBeNull()->and(DataVersion::current())->toBe($before);
});

it('refuses to delete a person who has a member request in any status, with an Arabic message', function () {
    IntakeTestKit::useKey();
    $person = Person::factory()->create();
    MemberRequest::factory()->create(['person_id' => $person->id, 'status' => MemberRequestStatus::Rejected, 'active_person_id' => null]);
    $before = DataVersion::current();

    $this->actingAs(writer('persons.delete'))->deleteJson(route('persons.destroy', $person))
        ->assertUnprocessable()
        ->assertJsonPath('errors.person.0', __('person_update.delete_has_member_request'));

    expect($person->fresh())->not->toBeNull()->and(DataVersion::current())->toBe($before);
});

it('deletes a person whose only case study is soft-deleted', function () {
    $person = Person::factory()->create();
    CaseStudy::factory()->create(['person_id' => $person->id])->delete();

    $this->actingAs(writer('persons.delete'))->delete(route('persons.destroy', $person))->assertRedirect();

    expect(Person::query()->find($person->id))->toBeNull();
});

it('offers a restore to who holds persons.delete when the id belongs to a deleted person', function () {
    $gone = Person::factory()->create();
    $gone->delete();

    $this->actingAs(writer('persons.create', 'persons.delete'))
        ->postJson(route('persons.store'), ['full_name' => 'اسم', 'national_id' => $gone->national_id])
        ->assertUnprocessable()
        ->assertJsonPath('errors.national_id.0', __('person_update.national_id_taken_restorable'));

    expect(session('restorable_person_id'))->toBe($gone->id)->and(Person::query()->count())->toBe(0);
});

it('gives everyone else a plain 422 without a restore offer', function () {
    $gone = Person::factory()->create();
    $gone->delete();

    $this->actingAs(writer('persons.create'))
        ->postJson(route('persons.store'), ['full_name' => 'اسم', 'national_id' => $gone->national_id])
        ->assertUnprocessable()
        ->assertJsonPath('errors.national_id.0', __('person_update.national_id_taken'));

    expect(session('restorable_person_id'))->toBeNull()->and(Person::onlyTrashed()->count())->toBe(1);
});

it('restores a deleted person with an audit entry, and refuses one who is not deleted', function () {
    $person = Person::factory()->create();
    $person->delete();
    $user = writer('persons.delete');

    $this->actingAs($user)->post(route('persons.restore', $person->id))->assertRedirect(route('persons.show', $person->id));

    expect($person->fresh())->not->toBeNull()->and(personLog($person, AuditEvent::Restored->value))->not->toBeNull();

    $this->actingAs($user)->postJson(route('persons.restore', $person->id))
        ->assertUnprocessable()
        ->assertJsonPath('errors.person.0', __('person_update.not_deleted'));
});

it('writes no audit entry and does not bump the data version when the transaction rolls back', function () {
    $this->app->bind(AuditLogger::class, fn () => new class extends AuditLogger
    {
        public function created(AuditLogName $log, Model $subject, array $attributes = []): void
        {
            throw new RuntimeException('audit failed');
        }
    });
    $before = DataVersion::current();

    expect(fn () => app(PersonService::class)->create(['full_name' => 'اسم فاشل']))->toThrow(RuntimeException::class);

    expect(Person::query()->count())->toBe(0)
        ->and(Activity::query()->where('log_name', AuditLogName::Person->value)->count())->toBe(0)
        ->and(DataVersion::current())->toBe($before);
});

it('rejects a sector outside the chosen governorate', function () {
    $governorate = Governorate::factory()->create();
    $otherSector = Sector::factory()->create();
    $region = Region::factory()->create(['sector_id' => $otherSector->id]);

    $this->actingAs(writer('persons.create'))
        ->postJson(route('persons.store'), ['full_name' => 'اسم', 'governorate_id' => $governorate->id, 'sector_id' => $otherSector->id, 'region_id' => $region->id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('governorate_id');
});

it('renders the add and edit pages', function () {
    $person = Person::factory()->create();

    $this->actingAs(writer('persons.create'))->get(route('persons.create'))
        ->assertInertia(fn (Assert $page) => $page->component('persons/create')->has('lookups'));
    $this->actingAs(writer('persons.update'))->get(route('persons.edit', $person))
        ->assertInertia(fn (Assert $page) => $page->component('persons/edit')->where('person.id', $person->id)->has('lookups'));
});

it('locks the person row before it deletes and checks the live studies on the locked row', function () {
    $stale = Person::factory()->create();
    CaseStudy::factory()->create(['person_id' => $stale->id]);
    $statements = [];
    DB::listen(function ($query) use (&$statements): void {
        $statements[] = strtolower($query->sql);
    });

    expect(fn () => app(PersonService::class)->delete($stale))->toThrow(ValidationException::class);

    $lock = collect($statements)->search(fn (string $sql): bool => str_contains($sql, 'from `persons`') && str_contains($sql, 'for update'));
    $check = collect($statements)->search(fn (string $sql): bool => str_contains($sql, 'from `case_studies`'));
    expect($lock)->not->toBeFalse()->and($lock)->toBeLessThan($check)
        ->and(Person::query()->find($stale->id))->not->toBeNull();
});

it('diffs and audits an edit against the locked row, not the copy the caller loaded', function () {
    $stale = Person::factory()->create(['full_name' => 'الاسم الأول']);
    Person::query()->whereKey($stale->id)->update(['full_name' => 'الاسم الثاني']);

    app(PersonService::class)->update($stale, ['full_name' => 'الاسم الثالث']);

    $entry = personLog($stale, 'updated');
    expect($entry->attribute_changes['old']['full_name'])->toBe('الاسم الثاني')
        ->and($entry->attribute_changes['attributes']['full_name'])->toBe('الاسم الثالث');
});
