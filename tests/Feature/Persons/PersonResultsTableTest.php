<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Person;
use App\Models\User;
use App\Support\DataVersion;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\CommittedData;

// These tests commit their rows (no RefreshDatabase); empty the tables afterwards so the next file does not collide on a random username.
beforeEach(fn () => CommittedData::track());
afterAll(fn () => CommittedData::purge());

function tableUser(): User
{
    Permission::findOrCreate('persons.view', 'web');

    return tap(User::factory()->create())->givePermissionTo('persons.view');
}

it('sends only the default visible columns to the page', function () {
    $person = Person::factory()->create();

    $this->actingAs(tableUser())->get(route('persons.index', ['q' => $person->national_id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('columns', ['full_name', 'national_id', 'phone_primary', 'governorate', 'sector', 'region', 'org_task'])
            ->has('results.data.0', fn (Assert $row) => $row
                ->hasAll(['id', 'full_name', 'national_id', 'phone_primary', 'governorate', 'sector', 'region', 'org_task'])
                ->missingAll(['gender', 'source', 'phone_secondary', 'id_status'])));
});

it('sends only the columns the user chose', function () {
    $user = tableUser();
    $user->forceFill(['ui_preferences' => ['person_columns' => ['source', 'gender']]])->save();
    $person = Person::factory()->create();

    $this->actingAs($user)->get(route('persons.index', ['q' => $person->national_id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('columns', ['full_name', 'gender', 'source'])
            ->has('results.data.0', fn (Assert $row) => $row
                ->hasAll(['id', 'full_name', 'gender', 'source'])
                ->missingAll(['national_id', 'phone_primary', 'governorate'])));
});

it('saves the column choice per user and shows it again', function () {
    $user = tableUser();

    $this->actingAs($user)->put(route('persons.columns.update'), ['columns' => ['phone_primary', 'sector']])
        ->assertRedirect();

    expect($user->fresh()->ui_preferences['person_columns'])->toBe(['full_name', 'phone_primary', 'sector']);

    $this->actingAs($user->fresh())->get(route('persons.index'))
        ->assertInertia(fn (Assert $page) => $page->where('columns', ['full_name', 'phone_primary', 'sector']));
});

it('rejects a column outside the allow-list with 422', function (mixed $columns) {
    $user = tableUser();

    $this->actingAs($user)->putJson(route('persons.columns.update'), ['columns' => $columns])
        ->assertUnprocessable();

    expect($user->fresh()->ui_preferences)->toBeNull();
})->with([
    'unknown name' => [['full_name', 'password']],
    'not an array' => ['full_name'],
    'empty' => [[]],
    'duplicates' => [['sector', 'sector']],
]);

it('does not audit the preference nor bump the data version', function () {
    $user = tableUser();
    $before = DataVersion::current();
    $activities = Activity::query()->count();

    $this->actingAs($user)->put(route('persons.columns.update'), ['columns' => ['sector']])->assertRedirect();

    expect(DataVersion::current())->toBe($before)
        ->and(Activity::query()->count())->toBe($activities);
});

it('keeps other preference keys when saving columns', function () {
    $user = tableUser();
    $user->forceFill(['ui_preferences' => ['theme' => 'dark']])->save();

    $this->actingAs($user)->put(route('persons.columns.update'), ['columns' => ['sector']]);

    expect($user->fresh()->ui_preferences)->toMatchArray(['theme' => 'dark']);
});

it('lists the cascading lookups for the filter panel', function () {
    $this->actingAs(tableUser())->get(route('persons.index'))
        ->assertInertia(fn (Assert $page) => $page->has('lookups.governorates')->has('lookups.sectors')
            ->has('lookups.regions')->has('lookups.orgTasks')->has('columnOptions', 14));
});

it('skips the search on a partial reload that only asks for the columns', function () {
    $user = tableUser();

    $this->actingAs($user)->get(route('persons.index', ['q' => 'خالد']), [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'persons/index',
        'X-Inertia-Partial-Data' => 'columns',
    ])->assertOk()->assertJsonMissingPath('props.results');
});
