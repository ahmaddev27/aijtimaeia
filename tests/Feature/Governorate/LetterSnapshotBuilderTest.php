<?php

use App\Enums\HousingType;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Services\Governorate\LetterSnapshotBuilder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function snapshotRequest(?Person $person): MemberRequest
{
    $request = new MemberRequest([
        'full_name' => 'اسم تجريبي',
        'family_size' => 3,
        'housing_type' => HousingType::Owned,
        'case_description' => 'وصف حالة تجريبي',
    ]);

    return $request->setRelation('person', $person);
}

it('keeps the id of a live person in the frozen row', function () {
    $person = Person::factory()->create();

    $rows = app(LetterSnapshotBuilder::class)->rows(new Collection([snapshotRequest($person)]));

    expect($rows[0]['national_id'])->toBe($person->national_id);
});

it('does not fail when the request has no person left to read', function () {
    $rows = app(LetterSnapshotBuilder::class)->rows(new Collection([snapshotRequest(null)]));

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['national_id'])->toBe('')
        ->and($rows[0]['region'])->toBe('');
});
