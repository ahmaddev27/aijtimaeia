<?php

use App\Models\OrgTask;
use App\Models\Person;
use App\Models\PersonRole;
use App\Services\Lookups\LookupMapCache;
use App\Services\Persons\PersonRoleTitleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->ownTask = OrgTask::factory()->create(['name' => 'مهمة الشخص']);
    $this->roleTask = OrgTask::factory()->create(['name' => 'مهمة الدور']);
    app(LookupMapCache::class)->forgetAll();
});

function roleTitles(): PersonRoleTitleService
{
    return app(PersonRoleTitleService::class);
}

it('joins the titles or task names of the roles in their order, without repeats', function () {
    $person = Person::factory()->create(['org_task_id' => $this->ownTask->id]);
    foreach (['صفة أولى', '', 'صفة أولى'] as $title) {
        PersonRole::factory()->create(['person_id' => $person->id, 'title' => $title, 'org_task_id' => $this->roleTask->id]);
    }

    expect(roleTitles()->titleOf($person))->toBe('صفة أولى، مهمة الدور');
});

it('takes the person\'s own task when there is no role, and null when there is nothing', function () {
    $tasked = Person::factory()->create(['org_task_id' => $this->ownTask->id]);
    $bare = Person::factory()->create(['org_task_id' => null]);

    expect(roleTitles()->titleOf($tasked))->toBe('مهمة الشخص')
        ->and(roleTitles()->titleOf($bare))->toBeNull();
});

it('cuts a long text at the width of the column', function () {
    $person = Person::factory()->create();
    foreach (['أ', 'ب'] as $letter) {
        PersonRole::factory()->create(['person_id' => $person->id, 'title' => str_repeat($letter, 150)]);
    }

    expect(mb_strlen((string) roleTitles()->titleOf($person)))->toBe(255);
});

it('answers every asked id, a soft-deleted person included, with a fixed number of queries', function () {
    $people = Person::factory()->count(5)->create(['org_task_id' => $this->ownTask->id]);
    PersonRole::factory()->create(['person_id' => $people[0]->id, 'title' => 'صفة أولى']);
    $people[1]->delete();
    $ids = $people->pluck('id')->all();
    roleTitles()->titlesOf([$ids[0]]); // warms the cached task names

    DB::enableQueryLog();
    $titles = roleTitles()->titlesOf([...$ids, 999999]);

    expect(DB::getQueryLog())->toHaveCount(2)
        ->and(array_keys($titles))->toBe([...$ids, 999999])
        ->and($titles[$ids[0]])->toBe('صفة أولى')
        ->and($titles[$ids[1]])->toBe('مهمة الشخص')
        ->and($titles[999999])->toBeNull();
});

it('reads nothing for nobody', function () {
    DB::enableQueryLog();

    expect(roleTitles()->titlesOf([]))->toBe([])->and(DB::getQueryLog())->toBe([]);
});
