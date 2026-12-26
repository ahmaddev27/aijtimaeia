<?php

use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckStatus;
use App\Models\CaseStudy;
use App\Models\ExternalCase;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Services\SheetCheck\SheetPeopleFinder;
use App\Services\SheetCheck\SheetReceipt;
use App\Services\SheetCheck\SheetRow;
use App\Services\SheetCheck\SheetRowResolver;
use App\Services\SheetCheck\SheetRowResult;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeNationalId;

uses(RefreshDatabase::class);

// The reads of the sheet check against real rows. Every name and ID is invented.

/** @param  list<string>  $permissions */
function finderUser(array $permissions = [], ?int $governorateId = null): User
{
    $user = User::factory()->create(['governorate_id' => $governorateId]);
    foreach ($permissions as $name) {
        $user->givePermissionTo(Permission::findOrCreate($name, 'web'));
    }

    return $user;
}

function finderRow(int $row, ?string $name, ?string $id = null): SheetRow
{
    return new SheetRow($row, null, $name, ArabicNormalizer::forSearch($name), $id, $id, $id === null ? SheetRow::ID_NONE : SheetRow::ID_VALID);
}

/**
 * @param  list<SheetRow>  $rows
 * @return list<SheetRowResult>
 */
function finderCheck(array $rows, User $user): array
{
    return app(SheetRowResolver::class)->resolve($rows, app(SheetPeopleFinder::class)->find($rows, $user), []);
}

function finderStudy(Person $person, ?string $frozenName = null, ?string $frozenId = null): CaseStudy
{
    return CaseStudy::factory()->disbursed()->create([
        'person_id' => $person->id,
        'person_snapshot' => ['full_name' => $frozenName ?? $person->full_name, 'national_id' => $frozenId ?? $person->national_id],
    ]);
}

function finderExternal(string $name, ?string $nationalId = null): ExternalPerson
{
    return ExternalPerson::factory()->create([
        'national_id' => $nationalId ?? FakeNationalId::withChecksum(),
        'full_name' => $name,
        'search_name' => ArabicNormalizer::forSearch($name),
    ]);
}

function finderCase(ExternalPerson $person, int $governorateId): ExternalCase
{
    return ExternalCase::factory()->disbursed()->create([
        'external_person_id' => $person->id,
        'governorate_id' => $governorateId,
        'person_snapshot' => ['full_name' => $person->full_name, 'national_id' => $person->national_id],
    ]);
}

function finderSeesAll(): User
{
    return finderUser(['external_cases.view', 'external_cases.all_governorates']);
}

it('joins the two registries on the ID and shows the payments of both', function () {
    $person = Person::factory()->create(['full_name' => 'محمد احمد الخطيب']);
    finderStudy($person);
    $external = finderExternal('محمد احمد الخطيب', $person->national_id);
    finderCase($external, Governorate::factory()->create()->id);

    $result = finderCheck([finderRow(2, 'محمد احمد الخطيب')], finderSeesAll())[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)
        ->and($result->person?->ref)->toBe('p:'.$person->id)
        ->and(array_map(fn (SheetReceipt $receipt): string => $receipt->type, $result->person->receipts))
        ->toEqualCanonicalizing([SheetReceipt::STUDY, SheetReceipt::EXTERNAL]);
});

it('counts only disbursed records that are not deleted', function () {
    $person = Person::factory()->create(['full_name' => 'محمد احمد الخطيب']);
    CaseStudy::factory()->create(['person_id' => $person->id]);
    finderStudy($person)->delete();

    $result = finderCheck([finderRow(2, 'محمد احمد الخطيب')], finderUser())[0];

    expect($result->status)->toBe(SheetCheckStatus::NotReceived)->and($result->person?->receipts)->toBe([]);
});

it('finds a person by another spelling, by the frozen name and by the frozen ID', function () {
    $oldId = FakeNationalId::withChecksum();
    $person = Person::factory()->create(['full_name' => 'سليم رائد العطار', 'other_names' => ['سليم رائد النمر']]);
    finderStudy($person, 'سليم رائد حمدان', $oldId);

    [$other, $frozen, $byOldId] = finderCheck(
        [finderRow(2, 'سليم رائد النمر'), finderRow(3, 'سليم رائد حمدان'), finderRow(4, 'نادر بسام الطويل', $oldId)],
        finderUser(),
    );

    expect($other->status)->toBe(SheetCheckStatus::Received)
        ->and($frozen->status)->toBe(SheetCheckStatus::Review)
        ->and($frozen->candidates[0]['entity']->ref)->toBe('p:'.$person->id)
        ->and($byOldId->status)->toBe(SheetCheckStatus::Review)
        ->and($byOldId->candidates[0]['entity']->ref)->toBe('p:'.$person->id);
});

it('finds a deleted person by the ID only', function () {
    $person = Person::factory()->create(['full_name' => 'محمد احمد الخطيب']);
    $person->delete();

    [$byName, $byId] = finderCheck([finderRow(2, 'محمد احمد الخطيب'), finderRow(3, null, $person->national_id)], finderUser());

    expect($byName->status)->toBe(SheetCheckStatus::NotFound)
        ->and($byId->person?->ref)->toBe('p:'.$person->id)
        ->and($byId->has(SheetCheckNote::Deleted))->toBeTrue();
});

it('finds an ID that is only kept as raw text', function () {
    $raw = FakeNationalId::withChecksum(false);
    $person = Person::factory()->create(['national_id' => null, 'national_id_raw' => $raw, 'id_status' => 'invalid_checksum']);

    $result = finderCheck([finderRow(2, null, $raw)], finderUser())[0];

    expect($result->person?->ref)->toBe('p:'.$person->id);
});

it('finds an ID whose leading zeros the registry lost', function (string $id, string $raw) {
    $person = Person::factory()->create(['national_id' => null, 'national_id_raw' => $raw, 'id_status' => 'invalid_format']);

    $result = finderCheck([finderRow(2, null, $id)], finderUser())[0];

    expect($result->person?->ref)->toBe('p:'.$person->id);
})->with([
    'eight digits kept' => ['012345674', '12345674'], // @fake-pii
    'seven digits kept' => ['001234566', '1234566'], // @fake-pii
]);

it('joins a humanitarian record to the registry person whose ID lost its leading zeros', function () {
    $person = Person::factory()->create([
        'full_name' => 'محمد احمد الخطيب',
        'national_id' => null,
        'national_id_raw' => '12345674',
        'id_status' => 'invalid_format',
    ]);
    $external = finderExternal('محمد احمد الخطيب', '012345674'); // @fake-pii
    finderCase($external, Governorate::factory()->create()->id);

    $result = finderCheck([finderRow(2, 'محمد احمد الخطيب', '012345674')], finderSeesAll())[0]; // @fake-pii

    expect($result->status)->toBe(SheetCheckStatus::Received)
        ->and($result->person?->ref)->toBe('p:'.$person->id);
});

it('never reads «لم يستلم» for a humanitarian payment the user may not see', function (bool $mayView) {
    $governorateId = Governorate::factory()->create()->id;
    $external = finderExternal('محمد احمد الخطيب');
    finderCase($external, $governorateId);
    $user = $mayView ? finderUser(['external_cases.view'], Governorate::factory()->create()->id) : finderUser();

    $results = finderCheck([finderRow(2, 'محمد احمد الخطيب'), finderRow(3, null, $external->national_id)], $user);

    foreach ($results as $result) {
        expect($result->status)->toBe(SheetCheckStatus::Review)
            ->and($result->person)->toBeNull()
            ->and($result->candidates)->toBe([])
            ->and($result->has(SheetCheckNote::HiddenRecord))->toBeTrue();
    }
})->with(['without the permission' => false, 'with another governorate' => true]);

it('shows a humanitarian payment of the user\'s own governorate', function () {
    $governorateId = Governorate::factory()->create()->id;
    finderCase(finderExternal('محمد احمد الخطيب'), $governorateId);

    $result = finderCheck([finderRow(2, 'محمد احمد الخطيب')], finderUser(['external_cases.view'], $governorateId))[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)->and($result->person?->personId)->toBeNull();
});

it('reads with the same number of statements whatever the number of rows', function () {
    $governorateId = Governorate::factory()->create()->id;
    $people = Person::factory()->count(20)->create();
    $people->each(fn (Person $person) => finderStudy($person));
    finderCase(finderExternal('نادر بسام الطويل'), $governorateId);
    $user = finderSeesAll();
    $rows = $people->values()->map(fn (Person $person, int $i): SheetRow => finderRow($i + 2, $person->full_name, $person->national_id))->all();

    $count = function (array $rows) use ($user): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(SheetPeopleFinder::class)->find($rows, $user);
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $count(array_slice($rows, 0, 1)); // the permissions of the user are read once

    expect($count($rows))->toBe($count(array_slice($rows, 0, 1)));
});
