<?php

use App\Models\Person;
use App\Services\CaseStudies\FilledFieldGuard;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakePhone;

function storedPerson(array $attributes): Person
{
    return (new Person)->setRawAttributes($attributes);
}

it('returns only the fields the person has no value for', function () {
    $person = storedPerson(['gender' => 'male', 'address' => null, 'birth_date' => '1990-05-01']);

    $blanks = (new FilledFieldGuard)->blanksToFill($person, [
        'gender' => 'male', 'address' => 'عنوان تجريبي', 'birth_date' => '1990-05-01', 'marital_status' => 'single',
    ]);

    expect($blanks)->toBe(['address' => 'عنوان تجريبي', 'marital_status' => 'single']);
});

it('rejects a different value for a field that has one, under the person key', function () {
    $phone = FakePhone::local();
    $other = substr($phone, 0, 9).(((int) $phone[9] + 1) % 10);
    $person = storedPerson(['gender' => 'male', 'phone_primary' => $phone]);

    try {
        (new FilledFieldGuard)->blanksToFill($person, ['gender' => 'female', 'phone_primary' => $other]);
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toBe(['person.gender', 'person.phone_primary']);

        return;
    }

    $this->fail('a locked field was changed without an error');
});

it('treats an empty submitted value as no change', function () {
    $person = storedPerson(['address' => 'عنوان محفوظ']);

    expect((new FilledFieldGuard)->blanksToFill($person, ['address' => '  ', 'gender' => null]))->toBe([]);
});

it('compares phones by their normalised form and names without diacritics', function () {
    $phone = FakePhone::local();
    $person = storedPerson(['phone_primary' => $phone, 'full_name' => 'محمد أحمد']);

    expect((new FilledFieldGuard)->blanksToFill($person, ['phone_primary' => '+970'.substr($phone, 1), 'full_name' => 'محمد  أحمد']))
        ->toBe([]);
});

it('keeps only the person fields of the form when collecting what was submitted', function () {
    expect((new FilledFieldGuard)->submitted(['gender' => 'male', 'national_id' => '1', 'address' => '', 'is_verified' => true]))
        ->toBe(['gender' => 'male']);
});
