<?php

use App\Enums\LookupType;
use App\Models\Committee;
use App\Models\Governorate;
use App\Models\LookupAlias;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Services\Lookups\LookupService;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function lookupManager(): User
{
    Permission::findOrCreate('lookups.manage', 'web');

    return User::factory()->create()->givePermissionTo('lookups.manage');
}

it('answers 403 on every lookup route without lookups.manage', function (string $method, string $name, array $params) {
    $this->actingAs(User::factory()->create());

    $this->call($method, route($name, $params))->assertForbidden();
})->with([
    'list' => ['get', 'admin.lookups.index', []],
    'create' => ['post', 'admin.lookups.store', ['type' => 'governorate']],
    'update' => ['put', 'admin.lookups.update', ['type' => 'governorate', 'id' => 1]],
    'delete' => ['delete', 'admin.lookups.destroy', ['type' => 'governorate', 'id' => 1]],
]);

it('computes name_normalized in the model and ignores a typed one', function () {
    $this->actingAs(lookupManager())
        ->post(route('admin.lookups.store', ['type' => 'org_task']), ['name' => 'مَسؤول  أبو عين', 'name_normalized' => 'خطأ'])
        ->assertRedirect();

    $task = OrgTask::query()->firstOrFail();

    expect($task->name_normalized)->toBe(ArabicNormalizer::forSearch('مَسؤول  أبو عين'))
        ->and($task->is_active)->toBeTrue();
});

it('creates a sector under a governorate and lists it', function () {
    $governorate = Governorate::factory()->create();

    $this->actingAs(lookupManager())
        ->post(route('admin.lookups.store', ['type' => 'sector']), ['name' => 'قاطع جديد', 'parent_id' => $governorate->id])
        ->assertRedirect();

    $this->get(route('admin.lookups.index', ['type' => 'sector']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/lookups/index')
            ->where('rows.0.name', 'قاطع جديد')
            ->where('rows.0.parent_id', $governorate->id)
            ->where('parents.0.id', $governorate->id));
});

it('requires a parent for sectors and rejects one for governorates', function () {
    $this->actingAs(lookupManager());

    $this->postJson(route('admin.lookups.store', ['type' => 'sector']), ['name' => 'قاطع'])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
    $this->postJson(route('admin.lookups.store', ['type' => 'governorate']), ['name' => 'محافظة', 'parent_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
});

it('rejects a duplicate name after normalisation under the same parent with an Arabic 422', function () {
    $sector = Sector::factory()->create(['name' => 'أبوعين']);

    $this->actingAs(lookupManager())
        ->postJson(route('admin.lookups.store', ['type' => 'sector']), ['name' => 'أبو عين', 'parent_id' => $sector->governorate_id])
        ->assertUnprocessable()
        ->assertJsonPath('errors.name.0', 'يوجد قاطع بهذا الاسم مسبقاً تحت الأب نفسه.');
});

it('allows the same name under another parent', function () {
    $sector = Sector::factory()->create(['name' => 'وسط']);
    $other = Governorate::factory()->create();

    $this->actingAs(lookupManager())
        ->postJson(route('admin.lookups.store', ['type' => 'sector']), ['name' => 'وسط', 'parent_id' => $other->id])
        ->assertRedirect();

    expect(Sector::query()->where('name', 'وسط')->count())->toBe(2)->and($sector->exists)->toBeTrue();
});

it('rejects renaming into an existing name but allows saving the same name', function () {
    Committee::factory()->create(['name' => 'لجنة الأولى']);
    $second = Committee::factory()->create(['name' => 'لجنة الثانية']);
    $this->actingAs(lookupManager());

    $this->putJson(route('admin.lookups.update', ['type' => 'committee', 'id' => $second->id]), ['name' => 'لجنة الأولى'])->assertUnprocessable();
    $this->putJson(route('admin.lookups.update', ['type' => 'committee', 'id' => $second->id]), ['name' => 'لجنة الثانية', 'is_active' => false])->assertRedirect();

    expect($second->fresh()->is_active)->toBeFalse();
});

it('does not let an update move a value to another parent', function () {
    $sector = Sector::factory()->create();

    $this->actingAs(lookupManager())
        ->putJson(route('admin.lookups.update', ['type' => 'sector', 'id' => $sector->id]), ['name' => 'جديد', 'parent_id' => 5])
        ->assertUnprocessable()->assertJsonValidationErrors('parent_id');
});

it('refuses to delete a value used by a person, in Arabic', function () {
    $task = OrgTask::factory()->create();
    Person::factory()->create(['org_task_id' => $task->id]);

    $this->actingAs(lookupManager())
        ->deleteJson(route('admin.lookups.destroy', ['type' => 'org_task', 'id' => $task->id]))
        ->assertUnprocessable()
        ->assertJsonPath('errors.lookup.0', fn (string $message) => str_contains($message, 'لا يمكن حذف'));

    expect(OrgTask::query()->whereKey($task->id)->exists())->toBeTrue();
});

it('refuses to delete a committee held by a role and a governorate that has sectors', function () {
    $committee = Committee::factory()->create();
    PersonRole::factory()->create(['committee_id' => $committee->id]);
    $sector = Sector::factory()->create();
    $this->actingAs(lookupManager());

    $this->deleteJson(route('admin.lookups.destroy', ['type' => 'committee', 'id' => $committee->id]))->assertUnprocessable();
    $this->deleteJson(route('admin.lookups.destroy', ['type' => 'governorate', 'id' => $sector->governorate_id]))->assertUnprocessable();
});

it('refuses to delete a governorate that still has an account with a validation error, not a server error', function () {
    $governorate = Governorate::factory()->create();
    User::factory()->governorateAccount($governorate)->create();
    $this->actingAs(lookupManager());

    $this->deleteJson(route('admin.lookups.destroy', ['type' => 'governorate', 'id' => $governorate->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lookup' => 'لا يمكن حذف محافظة مرتبط بها حساب. عطّلها بدلاً من ذلك.']);
    expect(Governorate::query()->whereKey($governorate->id)->exists())->toBeTrue();
});

it('deletes an unused value together with its aliases', function () {
    $region = Region::factory()->create();
    $this->actingAs(lookupManager());

    LookupAlias::factory()->create(['type' => 'region', 'scope_id' => 0, 'target_id' => $region->id]);
    $this->deleteJson(route('admin.lookups.destroy', ['type' => 'region', 'id' => $region->id]))->assertRedirect();

    expect(Region::query()->count())->toBe(0)->and(LookupAlias::query()->count())->toBe(0);
});

it('bumps the data version after a change and shows the new value in the list at once', function () {
    $before = DataVersion::current();

    $this->actingAs(lookupManager())->post(route('admin.lookups.store', ['type' => 'committee']), ['name' => 'لجنة جديدة']);

    expect(DataVersion::current())->toBeGreaterThan($before);
    $this->get(route('admin.lookups.index', ['type' => 'committee']))
        ->assertInertia(fn (Assert $page) => $page->where('rows.0.name', 'لجنة جديدة'));
});

it('filters the list by a name search', function () {
    OrgTask::factory()->create(['name' => 'مهمة ألفا']);
    OrgTask::factory()->create(['name' => 'مهمة بيتا']);

    $this->actingAs(lookupManager())->get(route('admin.lookups.index', ['type' => 'org_task', 'search' => 'ألفا']))
        ->assertInertia(fn (Assert $page) => $page->has('rows', 1)->where('rows.0.name', 'مهمة ألفا'));
});

it('drops the cached lookup maps after a change so the new value shows at once', function () {
    $maps = app(LookupMapCache::class);
    expect($maps->committees())->toBe([]);

    $this->actingAs(lookupManager())->post(route('admin.lookups.store', ['type' => 'committee']), ['name' => 'لجنة الخريطة']);

    expect(array_values($maps->committees()))->toBe(['لجنة الخريطة']);
});

it('keeps the lookup map cache untouched while the transaction is still open', function () {
    $maps = app(LookupMapCache::class);
    $maps->committees();

    DB::transaction(function () {
        app(LookupService::class)->create(LookupType::Committee, ['name' => 'لجنة داخل المعاملة']);

        expect(Cache::has('lookup:committees'))->toBeTrue();
    });

    expect(Cache::has('lookup:committees'))->toBeFalse();
});
