<?php

use App\Models\Person;
use App\Support\BulkUpdateByKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('writes different values to many rows with one statement, nulls and JSON included, and leaves updated_at alone', function () {
    $people = Person::factory()->count(5)->create(['phone_secondary' => null]);
    $before = $people->map(fn (Person $p) => $p->fresh()->updated_at)->all();
    $rows = $people->map(fn (Person $p, int $i) => [
        'id' => $p->id,
        'phone_secondary' => $i === 0 ? null : 'x'.$i,
        'other_names' => $i === 1 ? null : json_encode(['اسم '.$i], JSON_UNESCAPED_UNICODE),
    ])->all();

    DB::enableQueryLog();
    $changed = (new BulkUpdateByKey)->update('persons', $rows, ['phone_secondary', 'other_names'], ['other_names']);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(1)->and($changed)->toBe(5);

    foreach ($people as $i => $person) {
        $fresh = $person->fresh();
        expect($fresh->phone_secondary)->toBe($i === 0 ? null : 'x'.$i)
            ->and($fresh->other_names)->toBe($i === 1 ? null : ['اسم '.$i])
            ->and($fresh->updated_at->equalTo($before[$i]))->toBeTrue();
    }
});

it('leaves rows outside the list untouched and splits a long list into chunks', function () {
    $other = Person::factory()->create(['phone_secondary' => 'keep']);
    $people = Person::factory()->count(3)->create();
    $rows = $people->map(fn (Person $p) => ['id' => $p->id, 'phone_secondary' => 'new'])->all();

    DB::enableQueryLog();
    (new BulkUpdateByKey)->update('persons', array_merge($rows, array_fill(0, BulkUpdateByKey::CHUNK, $rows[0])), ['phone_secondary']);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(2)->and($other->fresh()->phone_secondary)->toBe('keep')
        ->and(Person::query()->where('phone_secondary', 'new')->count())->toBe(3);
});

it('refuses a table or column name that is not a plain identifier', function () {
    expect(fn () => (new BulkUpdateByKey)->update('persons', [['id' => 1, 'a' => 'b']], ['a` = 1; --']))->toThrow(InvalidArgumentException::class)
        ->and(fn () => (new BulkUpdateByKey)->update('persons; drop', [['id' => 1, 'a' => 'b']], ['a']))->toThrow(InvalidArgumentException::class);
});
