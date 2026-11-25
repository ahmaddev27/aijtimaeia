<?php

use App\Models\OrgTask;
use App\Models\Person;
use App\Services\PersonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function rejected(array $attributes): array
{
    try {
        app(PersonService::class)->update(Person::factory()->create(), $attributes);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('stores birth date, marital status, address and org task through update', function () {
    $person = Person::factory()->create();
    $task = OrgTask::factory()->create();

    app(PersonService::class)->update($person, [
        'birth_date' => '1985-02-03',
        'marital_status' => 'widowed',
        'address' => "  حي   الأمل \n",
        'org_task_id' => $task->id,
    ]);

    $fresh = $person->fresh();
    expect($fresh->birth_date->format('Y-m-d'))->toBe('1985-02-03')
        ->and($fresh->marital_status->value)->toBe('widowed')
        ->and($fresh->address)->toBe('حي الأمل')
        ->and($fresh->org_task_id)->toBe($task->id);
});

it('clears optional fields when they are sent blank', function () {
    $person = Person::factory()->create(['address' => 'حي', 'phone_secondary' => '0599111111']); // @fake-pii

    app(PersonService::class)->update($person, ['address' => '', 'phone_secondary' => null]);

    expect($person->fresh()->address)->toBeNull()->and($person->fresh()->phone_secondary)->toBeNull();
});

it('rejects bad values with an Arabic message under the field', function (array $attributes, string $field, string $key) {
    expect(rejected($attributes))->toBe([$field => [__('person_update.'.$key)]]);
})->with([
    'impossible date' => [['birth_date' => '2020-02-31'], 'birth_date', 'birth_date_invalid'],
    'future date' => [['birth_date' => '2999-01-01'], 'birth_date', 'birth_date_invalid'],
    'too old' => [['birth_date' => '1800-01-01'], 'birth_date', 'birth_date_invalid'],
    'unknown marital status' => [['marital_status' => 'x'], 'marital_status', 'marital_status_invalid'],
    'long address' => [['address' => str_repeat('ا', 256)], 'address', 'address_too_long'],
    'bad org task' => [['org_task_id' => 'abc'], 'org_task_id', 'lookup_invalid'],
    'unsupported field' => [['is_leadership' => true], 'is_leadership', 'unsupported_field'],
]);
