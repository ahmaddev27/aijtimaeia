<?php

use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckReason;
use App\Enums\SheetCheckStatus;
use App\Services\SheetCheck\SheetPeople;
use App\Services\SheetCheck\SheetReceipt;
use App\Services\SheetCheck\SheetRow;
use App\Services\SheetCheck\SheetRowResolver;
use App\Services\SheetCheck\SheetRowResult;
use Tests\Support\SheetRules;

// Every branch of the matching rules, with hand-built people and invented names and IDs.

it('A: ties a row to the holder of its ID', function (?string $name) {
    $result = SheetRules::resolve([SheetRules::row(2, $name, SheetRules::ID)], [SheetRules::person(1, 'محمد احمد الخطيب', true)], [SheetRules::ID => ['p:1']])[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)
        ->and($result->matchedBy)->toBe(SheetRowResult::BY_ID)
        ->and($result->person?->ref)->toBe('p:1')
        ->and($result->candidates)->toBe([]);
})->with(['the same name' => 'محمد احمد الخطيب', 'a shorter name' => 'محمد الخطيب', 'the family name first' => 'الخطيب محمد احمد', 'no name' => null]);

it('A: ties on the first and last name and says the name differs', function () {
    $result = SheetRules::resolve([SheetRules::row(2, 'محمد سالم النجار', SheetRules::ID)], [SheetRules::person(1, 'محمد احمد علي النجار')], [SheetRules::ID => ['p:1']])[0];

    expect($result->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($result->reason)->toBe(SheetCheckReason::NoStudy)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::NameDiffers]);
});

it('A: asks when the ID belongs to a stranger with the same first and father name', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد علي الخطيب', SheetRules::ID)],
        [SheetRules::person(1, 'محمد احمد سالم النجار', true), SheetRules::person(2, 'محمد احمد علي الخطيب')],
        [SheetRules::ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::IdNameConflict])
        ->and(SheetRules::refs($result))->toBe(['p:1', 'p:2']);
});

dataset('relatives', [
    'a brother' => ['محمد سالم وليد النجار', 'احمد سالم وليد النجار'],
    'the father' => ['سالم وليد النجار', 'محمد سالم وليد النجار'],
    'a cousin' => ['محمد سالم وليد النجار', 'محمد خالد سمير النجار'],
    'the father of a son named after his grandfather' => ['محمد سالم النجار', 'سالم محمد النجار'],
    'an uncle' => ['محمد سالم احمد النجار', 'محمد احمد سالم النجار'],
    'an uncle with one name more' => ['محمد سالم احمد النجار', 'محمد احمد سالم علي النجار'],
    'an uncle with one name more and names that look alike' => ['سالم محمد احمد النجار', 'سالم احمد محمد علي النجار'],
]);

it('A: asks when the ID is a relative\'s and somebody else has the name of the row', function (string $name, string $holder) {
    $result = SheetRules::resolve(
        [SheetRules::row(2, $name, SheetRules::ID)],
        [SheetRules::person(1, $holder, true), SheetRules::person(2, $name)],
        [SheetRules::ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::IdNameConflict])
        ->and(SheetRules::refs($result))->toBe(['p:1', 'p:2']);
})->with('relatives');

it('A: believes the ID and says the name differs when nobody else has the name of the row', function (string $name, string $holder) {
    $result = SheetRules::resolve([SheetRules::row(2, $name, SheetRules::ID)], [SheetRules::person(1, $holder, true)], [SheetRules::ID => ['p:1']])[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)
        ->and($result->matchedBy)->toBe(SheetRowResult::BY_ID)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::NameDiffers]);
})->with('relatives');

it('A: asks when the ID is a cousin\'s and the name of the row is a shorter form of somebody else\'s', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد سالم وليد النجار', SheetRules::ID)],
        [SheetRules::person(1, 'محمد خالد سمير النجار', true), SheetRules::person(2, 'محمد سالم وليد احمد النجار')],
        [SheetRules::ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::IdNameConflict])
        ->and(SheetRules::refs($result))->toBe(['p:1', 'p:2']);
});

it('A: asks when two people hold the ID', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب', SheetRules::ID)],
        [SheetRules::person(1, 'محمد احمد الخطيب'), SheetRules::person(2, 'سالم وليد حداد')],
        [SheetRules::ID => ['p:1', 'p:2']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)->and(SheetRules::refs($result))->toBe(['p:1', 'p:2']);
});

it('A: asks about another paid person with the name of an unpaid holder', function (?string $name) {
    $result = SheetRules::resolve(
        [SheetRules::row(2, $name, SheetRules::ID)],
        [SheetRules::person(1, 'محمد احمد الخطيب'), SheetRules::person(2, 'محمد احمد خطيب', true)],
        [SheetRules::ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($result))->toContain(SheetCheckNote::RecipientSimilar)
        ->and(SheetRules::refs($result))->toBe(['p:2', 'p:1']);
})->with(['a row with a name' => 'محمد احمد الخطيب', 'a row with the ID only' => null]);

it('A: asks about a paid record that was frozen with the ID', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب', SheetRules::ID)],
        [SheetRules::person(1, 'محمد احمد الخطيب'), SheetRules::person(2, 'سالم وليد حداد', true)],
        [SheetRules::ID => ['p:1']],
        [SheetRules::ID => ['p:2']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)->and(SheetRules::refs($result))->toBe(['p:2', 'p:1']);
});

it('A: asks when the ID holder\'s name needs a changed letter and somebody else has the name of the row', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'احمد سالم محمد النجار', SheetRules::ID)],
        [SheetRules::person(1, 'احمد سالم احمد النجار', true), SheetRules::person(2, 'احمد سالم محمد النجار')],
        [SheetRules::ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::IdNameConflict])
        ->and(SheetRules::refs($result))->toBe(['p:1', 'p:2']);
});

it('A: lets the ID win when no letter of the holder\'s name had to change', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد النجار', SheetRules::ID)],
        [SheetRules::person(1, 'محمد احمد سالم النجار', true), SheetRules::person(2, 'محمد احمد النجار')],
        [SheetRules::ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)
        ->and($result->matchedBy)->toBe(SheetRowResult::BY_ID)
        ->and($result->person?->ref)->toBe('p:1')
        ->and(SheetRules::notes($result))->toBe([]);
});

it('A: says nothing about the same ID with a name hidden from this user', function (?string $name) {
    $hidden = SheetRules::person(1, 'محمد احمد الخطيب', state: ['ref' => 'e:1', 'hidden' => true, 'offerable' => false]);
    $result = SheetRules::resolve([SheetRules::row(2, $name, SheetRules::ID)], [$hidden], [SheetRules::ID => ['e:1']])[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::HiddenRecord])
        ->and($result->candidates)->toBe([]);
})->with(['the own name' => 'محمد احمد الخطيب', 'a shorter name' => 'محمد الخطيب', 'a stranger\'s name' => 'نادر بسام الطويل', 'no name' => null]);

it('A: offers the visible people next to a hidden ID holder', function (array $holders) {
    $hidden = SheetRules::person(1, 'محمد احمد الخطيب', state: ['ref' => 'e:1', 'hidden' => true, 'offerable' => false]);
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'نادر بسام الطويل', SheetRules::ID)],
        [$hidden, SheetRules::person(2, 'نادر بسام الطويل')],
        [SheetRules::ID => $holders],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::HiddenRecord])
        ->and(SheetRules::refs($result))->toBe(['p:2']);
})->with(['a namesake' => [['e:1']], 'a second holder' => [['e:1', 'p:2']]]);

it('A: does not count an ID holder left out of the ten a second time', function () {
    $row = SheetRules::row(2, 'احمد وليد سالم النجار', SheetRules::ID);
    $known = ['p:1' => SheetRules::person(1, 'احمد وليد سالم النجار')];
    foreach (range(2, 10) as $id) {
        $known["p:{$id}"] = SheetRules::person($id, 'وليد سالم النجار');
    }
    $near = array_keys($known);
    $known['p:20'] = SheetRules::person(20, 'وليد سالم النجار');
    $people = new SheetPeople($known, [$row->key => $near], [SheetRules::ID => ['p:20']], [], [$row->key => 1]);

    $result = app(SheetRowResolver::class)->resolve([$row], $people, [])[0];

    expect(SheetRules::notes($result))->toBe([SheetCheckNote::IdNameConflict])
        ->and(SheetRules::refs($result))->toHaveCount(10)->toContain('p:20')
        ->and($result->moreCandidates)->toBe(1);
});

it('B: ties the only holder of a name and says why not received', function () {
    $result = SheetRules::resolve([SheetRules::row(2, 'محمد احمد الخطيب', SheetRules::ID)], [SheetRules::person(1, 'محمد احمد الخطيب', state: ['pending' => true])])[0];

    expect($result->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($result->reason)->toBe(SheetCheckReason::Pending)
        ->and($result->matchedBy)->toBe(SheetRowResult::BY_NAME)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::IdUnknown]);
});

it('B: says when only a kept spelling fits', function () {
    $person = SheetRules::person(1, 'محمد احمد الخطيب', true, ['others' => ['محمد احمد المصري']]);
    $result = SheetRules::resolve([SheetRules::row(2, 'محمد احمد المصري')], [$person])[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)->and(SheetRules::notes($result))->toBe([SheetCheckNote::OtherSpelling]);
});

it('B: asks before «لم يستلم» when a paid person could be meant', function (string $paidName, array $state) {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب')],
        [SheetRules::person(1, 'محمد احمد الخطيب'), SheetRules::person(2, $paidName, true, $state)],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::RecipientSimilar])
        ->and(SheetRules::refs($result))->toBe(['p:2', 'p:1']);
})->with([
    'other words order' => ['الخطيب محمد احمد', []],
    'a longer name' => ['محمد احمد علي الخطيب', []],
    'one letter in a later word' => ['محمد احمد الخطيبي', []],
    'the name at the time of payment' => ['سالم وليد حداد', ['frozen' => ['محمد احمد الخطيب']]],
]);

it('B: never ties brothers to each other', function (string $mine, string $brother) {
    $unpaid = SheetRules::resolve([SheetRules::row(2, $mine)], [SheetRules::person(1, $mine), SheetRules::person(2, $brother, true)])[0];
    $alone = SheetRules::resolve([SheetRules::row(2, $mine)], [SheetRules::person(2, $brother, true)])[0];

    expect($unpaid->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($unpaid->person?->ref)->toBe('p:1')
        ->and($alone->status)->toBe(SheetCheckStatus::Review)
        ->and($alone->person)->toBeNull();
})->with([
    ['احمد سالم النجار', 'محمد سالم النجار'],
    ['حسن سالم النجار', 'حسين سالم النجار'],
]);

it('B: tells several holders apart by the governorate', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب', state: ['governorate' => 2])],
        [SheetRules::person(1, 'محمد احمد الخطيب', state: ['governorate' => 1]), SheetRules::person(2, 'محمد احمد الخطيب', state: ['governorate' => 2])],
    )[0];

    expect($result->person?->ref)->toBe('p:2')
        ->and($result->status)->toBe(SheetCheckStatus::NotReceived)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::GovernorateUsed]);
});

it('B: asks which of several holders when one of them was paid', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب', state: ['governorate' => 1])],
        [SheetRules::person(1, 'محمد احمد الخطيب', state: ['governorate' => 1]), SheetRules::person(2, 'محمد احمد الخطيب', true, ['governorate' => 2])],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::SameNameSeveral])
        ->and(SheetRules::refs($result))->toBe(['p:2', 'p:1']);
});

it('B: asks about a similar paid person when several holders of a name were not paid', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب')],
        [SheetRules::person(1, 'محمد احمد الخطيب'), SheetRules::person(2, 'محمد احمد الخطيب'), SheetRules::person(3, 'محمد احمد علي الخطيب', true)],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::RecipientSimilar])
        ->and(SheetRules::refs($result))->toBe(['p:3', 'p:1', 'p:2']);
});

it('B: says not received when none of several holders was paid', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب')],
        [SheetRules::person(1, 'محمد احمد الخطيب'), SheetRules::person(2, 'محمد احمد الخطيب', state: ['pending' => true])],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($result->person)->toBeNull()
        ->and($result->reason)->toBe(SheetCheckReason::Pending)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::SameNameNone]);
});

it('B: answers a name nobody has exactly', function (
    ?string $name,
    ?string $known,
    bool $paid,
    SheetCheckStatus $status,
    ?SheetCheckReason $reason,
    array $notes,
) {
    $result = SheetRules::resolve([SheetRules::row(2, $name)], $known === null ? [] : [SheetRules::person(1, $known, $paid)])[0];

    expect($result->status)->toBe($status)->and($result->reason)->toBe($reason)->and(SheetRules::notes($result))->toBe($notes);
})->with([
    'a paid near name' => ['سليم رائد العطار', 'سليم رائد العطاري', true, SheetCheckStatus::Review, null, [SheetCheckNote::NearNames]],
    '«ابو» with another number of words' => ['محمد احمد شمالي', 'محمد احمد علي ابو شمالي', true, SheetCheckStatus::Review, null, [SheetCheckNote::NearNames]],
    '«ال» with another number of words' => ['محمد احمد خطيب', 'محمد احمد علي الخطيب', true, SheetCheckStatus::Review, null, [SheetCheckNote::NearNames]],
    'a paid similar name' => ['ماجد وليد سامر نصار', 'ماجد وليد سامر حداد', true, SheetCheckStatus::Review, null, [SheetCheckNote::RecipientSimilar]],
    'an unpaid near name' => ['خالد سمير حمدان', 'خالد سمير حمداني', false, SheetCheckStatus::NotReceived, SheetCheckReason::NearOnly, []],
    'an unpaid similar name' => ['ماجد وليد سامر نصار', 'ماجد وليد سامر حداد', false, SheetCheckStatus::NotFound, SheetCheckReason::NotRegistered, []],
    'nobody' => ['نادر بسام الطويل', null, false, SheetCheckStatus::NotFound, SheetCheckReason::NotRegistered, []],
    'one word' => ['نادر', null, false, SheetCheckStatus::Review, null, [SheetCheckNote::IncompleteName]],
    'no name' => [null, null, false, SheetCheckStatus::Review, null, [SheetCheckNote::NoIdentity]],
]);

it('B: ties the only person whose name only leaves middle names out', function (
    string $name,
    string $known,
    bool $paid,
    SheetCheckStatus $status,
    ?SheetCheckReason $reason,
) {
    $result = SheetRules::resolve([SheetRules::row(2, $name)], [SheetRules::person(1, $known, $paid)])[0];

    expect($result->status)->toBe($status)
        ->and($result->reason)->toBe($reason)
        ->and($result->matchedBy)->toBe(SheetRowResult::BY_NAME)
        ->and($result->person?->ref)->toBe('p:1')
        ->and($result->notes)->toBe([['note' => SheetCheckNote::OtherSpelling, 'detail' => 'الاسم في السجل: '.$known]]);
})->with([
    'paid' => ['سليم رائد العطار', 'سليم رائد فواد العطار', true, SheetCheckStatus::Received, null],
    'not paid' => ['سليم رائد العطار', 'سليم رائد فواد العطار', false, SheetCheckStatus::NotReceived, SheetCheckReason::NoStudy],
    'the row is the longer one' => ['سليم رائد فواد العطار', 'سليم رائد العطار', true, SheetCheckStatus::Received, null],
]);

it('B: ties a short form when the governorates do not contradict', function (?int $rowGovernorate, ?int $personGovernorate) {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'سليم رائد العطار', state: ['governorate' => $rowGovernorate])],
        [SheetRules::person(1, 'سليم رائد فواد العطار', true, ['governorate' => $personGovernorate])],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)->and($result->person?->ref)->toBe('p:1');
})->with(['equal' => [1, 1], 'none in the row' => [null, 1], 'none in the registry' => [1, null]]);

it('B: asks about a similar paid person before a short form reads «لم يستلم»', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'سليم رائد العطار')],
        [SheetRules::person(1, 'سليم رائد فواد العطار'), SheetRules::person(2, 'حسن سليم رائد العطار', true)],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and(SheetRules::notes($result))->toContain(SheetCheckNote::RecipientSimilar)
        ->and(SheetRules::refs($result))->toBe(['p:2', 'p:1']);
});

it('B: still asks about a short form that is not safe to tie', function (
    string $name,
    ?string $id,
    array $rowState,
    array $personState,
    ?array $second,
    array $notes,
    array $refs,
) {
    $known = [SheetRules::person(1, 'سليم رائد فواد العطار', true, $personState)];
    if ($second !== null) {
        $known[] = SheetRules::person(2, 'سليم رائد سمير العطار', state: $second);
    }
    $result = SheetRules::resolve([SheetRules::row(2, $name, $id, $rowState)], $known)[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and(SheetRules::notes($result))->toBe($notes)
        ->and(SheetRules::refs($result))->toBe($refs);
})->with([
    'another governorate' => ['سليم رائد العطار', null, ['governorate' => 1], ['governorate' => 2], null, [SheetCheckNote::NearNames], ['p:1']],
    'a second person whose own name it is' => ['سليم رائد العطار', null, [], [], [], [SheetCheckNote::NearNames], ['p:1', 'p:2']],
    'an unknown ID' => ['سليم رائد العطار', SheetRules::ID, [], [], null, [SheetCheckNote::NearNames, SheetCheckNote::IdUnknown], ['p:1']],
    'an unusable ID text' => ['سليم رائد العطار', null, ['idState' => SheetRow::ID_UNUSABLE], [], null, [SheetCheckNote::NearNames, SheetCheckNote::IdInvalid], ['p:1']],
    'a two-word name' => ['سليم العطار', null, [], [], null, [SheetCheckNote::NearNames], ['p:1']],
    'a hidden second person' => ['سليم رائد العطار', null, [], [], ['ref' => 'e:2', 'hidden' => true, 'offerable' => false], [SheetCheckNote::HiddenRecord, SheetCheckNote::NearNames], ['p:1']],
]);

it('B: keeps an unpaid short form of another governorate as a near name only', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'سليم رائد العطار', state: ['governorate' => 1])],
        [SheetRules::person(1, 'سليم رائد فواد العطار', state: ['governorate' => 2])],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($result->reason)->toBe(SheetCheckReason::NearOnly)
        ->and($result->person)->toBeNull();
});

it('B: asks when the only paid person of the name has another ID than the unknown one of the row', function (string $idState, array $notes) {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب', SheetRules::ID, ['idState' => $idState])],
        [SheetRules::person(1, 'محمد احمد الخطيب', true, ['nationalId' => '900000019'])], // @fake-pii
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and(SheetRules::notes($result))->toBe($notes)
        ->and(SheetRules::refs($result))->toBe(['p:1']);
})->with([
    'a valid ID' => [SheetRow::ID_VALID, [SheetCheckNote::RecipientSimilar, SheetCheckNote::IdUnknown]],
    'a padded ID' => [SheetRow::ID_PADDED, [SheetCheckNote::RecipientSimilar, SheetCheckNote::IdUnknown, SheetCheckNote::IdPadded]],
]);

it('B: asks about the other ID also after the governorate told the holders apart', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب', SheetRules::ID, ['governorate' => 1])],
        [
            SheetRules::person(1, 'محمد احمد الخطيب', true, ['governorate' => 1, 'nationalId' => '900000019']), // @fake-pii
            SheetRules::person(2, 'محمد احمد الخطيب', state: ['governorate' => 2]),
        ],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::RecipientSimilar, SheetCheckNote::IdUnknown])
        ->and(SheetRules::refs($result))->toContain('p:1');
});

it('B: ties the name when the two IDs do not clearly name two people', function (
    string $id,
    string $idState,
    ?string $personId,
    bool $paid,
    array $frozenIds,
    SheetCheckStatus $status,
    SheetCheckNote $note,
) {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب', $id, ['idState' => $idState])],
        [SheetRules::person(1, 'محمد احمد الخطيب', $paid, ['nationalId' => $personId])],
        frozenIds: $frozenIds,
    )[0];

    expect($result->status)->toBe($status)
        ->and($result->person?->ref)->toBe('p:1')
        ->and(SheetRules::notes($result))->toBe([$note]);
})->with([
    'the person has a wrong check digit' => [SheetRules::ID, SheetRow::ID_VALID, '900000002', true, [], SheetCheckStatus::Received, SheetCheckNote::IdUnknown], // @fake-pii
    'the row has a wrong check digit' => ['900000002', SheetRow::ID_BAD_CHECK, '900000019', true, [], SheetCheckStatus::Received, SheetCheckNote::IdInvalid], // @fake-pii
    'the person has no ID' => [SheetRules::ID, SheetRow::ID_VALID, null, true, [], SheetCheckStatus::Received, SheetCheckNote::IdUnknown],
    'the paid record was frozen with the row\'s ID' => [SheetRules::ID, SheetRow::ID_VALID, '900000019', true, [SheetRules::ID => ['p:1']], SheetCheckStatus::Received, SheetCheckNote::IdUnknown], // @fake-pii
    'the person was not paid' => [SheetRules::ID, SheetRow::ID_VALID, '900000019', false, [], SheetCheckStatus::NotReceived, SheetCheckNote::IdUnknown], // @fake-pii
]);

it('B: keeps the hidden answer for another ID whose only payment is hidden', function () {
    $result = SheetRules::resolve(
        [SheetRules::row(2, 'محمد احمد الخطيب', SheetRules::ID)],
        [SheetRules::person(1, 'محمد احمد الخطيب', state: ['hidden' => true, 'nationalId' => '900000019'])], // @fake-pii
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::HiddenRecord, SheetCheckNote::IdUnknown]);
});

it('B: answers a valid ID without a name that nobody holds', function () {
    $result = SheetRules::resolve([SheetRules::row(2, null, SheetRules::ID)], [])[0];

    expect($result->status)->toBe(SheetCheckStatus::NotFound)
        ->and($result->reason)->toBe(SheetCheckReason::NotRegistered)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::IdUnknown]);
});

it('C: asks, and shows nothing, when the paid person may not be seen', function (string $known) {
    $hidden = SheetRules::person(1, $known, state: ['ref' => 'e:1', 'hidden' => true, 'offerable' => false]);
    $result = SheetRules::resolve([SheetRules::row(2, 'محمد احمد الخطيب')], [$hidden])[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and($result->candidates)->toBe([])
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::HiddenRecord]);
})->with(['the same name' => 'محمد احمد الخطيب', 'a near name' => 'محمد احمد علي الخطيب']);

it('C: asks when the tied person has only a hidden payment, and counts a visible one', function () {
    $rows = [SheetRules::row(2, 'محمد احمد الخطيب')];
    $only = SheetRules::resolve($rows, [SheetRules::person(1, 'محمد احمد الخطيب', state: ['hidden' => true])])[0];
    $more = SheetRules::resolve($rows, [SheetRules::person(1, 'محمد احمد الخطيب', true, ['hidden' => true])])[0];

    expect($only->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($only))->toBe([SheetCheckNote::HiddenRecord])
        ->and($more->status)->toBe(SheetCheckStatus::Received)
        ->and(SheetRules::notes($more))->toBe([SheetCheckNote::HiddenMore]);
});

it('C: asks when a hidden person with exactly the name was paid too', function (bool $paid) {
    $hidden = SheetRules::person(2, 'محمد احمد الخطيب', state: ['ref' => 'e:2', 'hidden' => true, 'offerable' => false]);
    $result = SheetRules::resolve([SheetRules::row(2, 'محمد احمد الخطيب')], [SheetRules::person(1, 'محمد احمد الخطيب', $paid), $hidden])[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::HiddenRecord])
        ->and(SheetRules::refs($result))->toBe(['p:1']);
})->with(['the visible one was paid' => true, 'the visible one was not paid' => false]);

it('E: applies a choice only while its list is the same', function () {
    $rows = [SheetRules::row(2, 'محمد احمد الخطيب')];
    $known = [SheetRules::person(1, 'محمد احمد الخطيب'), SheetRules::person(2, 'محمد احمد الخطيب', true)];
    $token = (string) SheetRules::resolve($rows, $known)[0]->choiceToken;

    $chosen = SheetRules::resolve($rows, $known, choices: [2 => ['ref' => 'p:1', 'token' => $token]])[0];
    $nobody = SheetRules::resolve($rows, $known, choices: [2 => ['ref' => 'none', 'token' => $token]])[0];
    $stale = SheetRules::resolve($rows, $known, choices: [2 => ['ref' => 'p:1', 'token' => str_repeat('0', 16)]])[0];

    expect($token)->toMatch('/^[0-9a-f]{16}$/')
        ->and($chosen->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($chosen->matchedBy)->toBe(SheetRowResult::BY_CHOICE)
        ->and(SheetRules::notes($chosen))->toBe([SheetCheckNote::ChosenByUser])
        ->and($nobody->status)->toBe(SheetCheckStatus::NotFound)
        ->and(SheetRules::notes($nobody))->toBe([SheetCheckNote::ChosenNone])
        ->and($stale->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($stale))->toContain(SheetCheckNote::ChoiceStale);
});

it('E: keeps asking about a hidden payment after «none of them»', function () {
    $rows = [SheetRules::row(2, 'محمد احمد الخطيب')];
    $known = [
        SheetRules::person(1, 'محمد احمد الخطيب'),
        SheetRules::person(2, 'محمد احمد الخطيب', true),
        SheetRules::person(3, 'محمد احمد الخطيب', state: ['ref' => 'e:3', 'hidden' => true, 'offerable' => false]),
    ];
    $token = (string) SheetRules::resolve($rows, $known)[0]->choiceToken;
    $result = SheetRules::resolve($rows, $known, choices: [2 => ['ref' => 'none', 'token' => $token]])[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($result))->toBe([SheetCheckNote::HiddenRecord, SheetCheckNote::ChosenNone]);
});

it('G: says when the amount or the day of the sheet differ, without changing the status', function (
    string $amount,
    ?string $currency,
    string $date,
    array $notes,
) {
    $receipts = [
        new SheetReceipt(SheetReceipt::STUDY, 1, '1/2026', '2026-03-05', '100.00', 'USD'),
        new SheetReceipt(SheetReceipt::EXTERNAL, 2, '2/2026', '2026-04-05', '50.50', 'USD'),
    ];
    $row = SheetRules::row(2, 'محمد احمد الخطيب', state: ['amount' => $amount, 'currency' => $currency, 'date' => $date]);
    $result = SheetRules::resolve([$row], [SheetRules::person(1, 'محمد احمد الخطيب', state: ['receipts' => $receipts])])[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)->and(SheetRules::notes($result))->toBe($notes);
})->with([
    'one receipt' => ['100', null, '2026-03-05', []],
    'the sum of a currency' => ['150.50', 'USD', '2026-04-05', []],
    'another currency' => ['100', 'ILS', '2026-03-05', [SheetCheckNote::AmountDiffers]],
    'another amount and day' => ['75', null, '2026-01-01', [SheetCheckNote::AmountDiffers, SheetCheckNote::DateDiffers]],
]);
