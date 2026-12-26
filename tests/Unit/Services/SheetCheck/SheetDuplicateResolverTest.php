<?php

use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckReason;
use App\Enums\SheetCheckStatus;
use Tests\Support\SheetRules;

// The same person twice in one sheet, with hand-built people and invented names and IDs.

it('counts a repeated row once and lists the other rows', function () {
    $rows = [SheetRules::row(2, 'محمد احمد الخطيب'), SheetRules::row(3, 'محمد احمد الخطيب'), SheetRules::row(4, 'نادر بسام الطويل'), SheetRules::row(5, 'نادر بسام الطويل')];
    $results = SheetRules::resolve($rows, [SheetRules::person(1, 'محمد احمد الخطيب', true)]);

    expect(SheetRules::repeats($results))->toBe([null, 2, null, 4])
        ->and($results[0]->duplicateRows)->toBe([3])
        ->and($results[0]->has(SheetCheckNote::Duplicate))->toBeTrue()
        ->and($results[2]->duplicateRows)->toBe([5]);
});

it('asks about two rows with one registered namesake', function () {
    $rows = [
        SheetRules::row(2, 'محمد احمد الخطيب', state: ['governorate' => 1]),
        SheetRules::row(3, 'محمد احمد الخطيب', state: ['governorate' => 2]),
    ];
    $results = SheetRules::resolve($rows, [SheetRules::person(1, 'محمد احمد الخطيب', true)]);

    expect($results[0]->status)->toBe(SheetCheckStatus::Received)
        ->and($results[1]->status)->toBe(SheetCheckStatus::Review)
        ->and($results[1]->duplicateOf)->toBeNull()
        ->and(SheetRules::notes($results[1]))->toBe([SheetCheckNote::SamePersonTwice])
        ->and(SheetRules::refs($results[1]))->toBe(['p:1']);
});

it('compares a third row with everything the repeats of the counted row said', function () {
    $rows = [
        SheetRules::row(2, 'محمد احمد الخطيب'),
        SheetRules::row(3, 'محمد احمد الخطيب', state: ['governorate' => 1]),
        SheetRules::row(4, 'محمد احمد الخطيب', state: ['governorate' => 2]),
    ];
    $results = SheetRules::resolve($rows, [SheetRules::person(1, 'محمد احمد الخطيب', true)]);

    expect(SheetRules::repeats($results))->toBe([null, 2, null])
        ->and($results[2]->status)->toBe(SheetCheckStatus::Review)
        ->and(SheetRules::notes($results[2]))->toBe([SheetCheckNote::SamePersonTwice]);
});

it('takes the rows tied by one ID for one person whatever their governorates', function () {
    $rows = [
        SheetRules::row(2, 'محمد احمد الخطيب', SheetRules::ID, ['governorate' => 1]),
        SheetRules::row(3, 'محمد احمد الخطيب', SheetRules::ID, ['governorate' => 2]),
        SheetRules::row(4, 'محمد احمد الخطيب', SheetRules::ID, ['governorate' => 1]),
    ];
    $results = SheetRules::resolve($rows, [SheetRules::person(1, 'محمد احمد الخطيب', true)], [SheetRules::ID => ['p:1']]);

    expect(SheetRules::repeats($results))->toBe([null, 2, 2]);
});

it('counts one ID with a shorter form of the name once', function () {
    $rows = [SheetRules::row(2, 'محمد احمد الخطيب', SheetRules::ID), SheetRules::row(3, 'محمد الخطيب', SheetRules::ID)];
    $results = SheetRules::resolve($rows, [SheetRules::person(1, 'محمد احمد الخطيب', true)], [SheetRules::ID => ['p:1']]);

    expect($results[1]->duplicateOf)->toBe(2)->and($results[0]->duplicateRows)->toBe([3]);
});

it('asks when the ID of a counted row stands beside a brother\'s name', function () {
    $rows = [SheetRules::row(2, 'محمد سالم وليد النجار', SheetRules::ID), SheetRules::row(3, 'احمد سالم وليد النجار', SheetRules::ID)];
    $results = SheetRules::resolve($rows, [SheetRules::person(1, 'محمد سالم وليد النجار', true)], [SheetRules::ID => ['p:1']]);

    expect($results[0]->status)->toBe(SheetCheckStatus::Received)
        ->and($results[1]->status)->toBe(SheetCheckStatus::Review)
        ->and($results[1]->duplicateOf)->toBeNull()
        ->and(SheetRules::notes($results[1]))->toBe([SheetCheckNote::SamePersonTwice])
        ->and(SheetRules::refs($results[1]))->toBe(['p:1']);
});

it('counts a person the user chose for a second row once', function () {
    $rows = [SheetRules::row(2, 'محمد احمد الخطيب', SheetRules::ID), SheetRules::row(3, 'محمد احمد الخطيب')];
    $known = [SheetRules::person(1, 'محمد احمد الخطيب', true), SheetRules::person(2, 'محمد احمد الخطيب')];
    $holders = [SheetRules::ID => ['p:1']];
    $token = (string) SheetRules::resolve($rows, $known, $holders)[1]->choiceToken;
    $results = SheetRules::resolve($rows, $known, $holders, choices: [3 => ['ref' => 'p:1', 'token' => $token]]);

    expect($results[1]->person?->ref)->toBe('p:1')
        ->and($results[1]->duplicateOf)->toBe(2)
        ->and($results[0]->duplicateRows)->toBe([3]);
});

it('learns neither the ID nor the governorate of a row the user chose', function () {
    $rows = [
        SheetRules::row(2, 'محمد احمد الخطيب'),
        SheetRules::row(3, 'محمد احمد الخطيبي', '900000019', ['governorate' => 1]), // @fake-pii
        SheetRules::row(4, 'محمد احمد الخطيب', '900000027', ['governorate' => 2]), // @fake-pii
    ];
    $known = [SheetRules::person(1, 'محمد احمد الخطيب', true)];
    $token = (string) SheetRules::resolve($rows, $known)[1]->choiceToken;
    $results = SheetRules::resolve($rows, $known, choices: [3 => ['ref' => 'p:1', 'token' => $token]]);

    expect($results[1]->person?->ref)->toBe('p:1')
        ->and(SheetRules::repeats($results))->toBe([null, 2, 2]);
});

it('takes one unknown ID beside different names for different people', function () {
    $rows = [
        SheetRules::row(2, 'نادر بسام سمير الطويل', SheetRules::ID),
        SheetRules::row(3, 'نادر بسام الطويل', SheetRules::ID),
        SheetRules::row(4, 'هاني فادي حداد', SheetRules::ID),
        SheetRules::row(5, null, SheetRules::ID),
    ];
    $results = SheetRules::resolve($rows, []);

    expect(SheetRules::repeats($results))->toBe([null, 2, null, 2])
        ->and($results[2]->status)->toBe(SheetCheckStatus::NotFound);
});

it('counts the rows of an unregistered person', function (array $sheet, array $repeats) {
    $rows = array_map(fn (array $row, int $i) => SheetRules::row($i + 2, ...$row), $sheet, array_keys($sheet));

    expect(SheetRules::repeats(SheetRules::resolve($rows, [])))->toBe($repeats);
})->with([
    'another ID after one was learned' => [
        [['نادر بسام الطويل', null], ['نادر بسام الطويل', '900000019'], ['نادر بسام الطويل', '900000027']], // @fake-pii
        [null, 2, null],
    ],
    'a name must fit every name of the counted row' => [
        [['محمد النجار', SheetRules::ID], ['محمد سالم النجار', SheetRules::ID], ['محمد علي النجار', SheetRules::ID]],
        [null, 2, null],
    ],
    'a shorter name and no name under the learned ID' => [
        [['نادر بسام الطويل', null], ['نادر بسام الطويل', SheetRules::ID], ['نادر الطويل', SheetRules::ID], [null, SheetRules::ID]],
        [null, 2, 2, 2],
    ],
    'a nameless row takes over the next name' => [
        [[null, SheetRules::ID], ['نادر بسام الطويل', SheetRules::ID], ['هاني فادي حداد', SheetRules::ID]],
        [null, 2, null],
    ],
    'father and son' => [
        [['محمد سالم النجار', SheetRules::ID], ['سالم محمد النجار', SheetRules::ID]],
        [null, null],
    ],
]);

it('counts two rows that were answered without a person', function () {
    $rows = [SheetRules::row(2, 'سليم رائد العطار'), SheetRules::row(3, 'سليم رائد العطار')];
    $results = SheetRules::resolve($rows, [SheetRules::person(1, 'سليم رائد العطاري')]);

    expect($results[0]->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($results[0]->reason)->toBe(SheetCheckReason::NearOnly)
        ->and(SheetRules::repeats($results))->toBe([null, 2]);
});

it('counts two rows of several unpaid namesakes only by one ID', function (?string $id, array $repeats) {
    $rows = [SheetRules::row(2, 'محمد احمد الخطيب', $id), SheetRules::row(3, 'محمد احمد الخطيب', $id)];
    $results = SheetRules::resolve($rows, [SheetRules::person(1, 'محمد احمد الخطيب'), SheetRules::person(2, 'محمد احمد الخطيب')]);

    expect($results[0]->has(SheetCheckNote::SameNameNone))->toBeTrue()
        ->and(SheetRules::repeats($results))->toBe($repeats);
})->with([
    'without an ID' => [null, [null, null]],
    'with one unknown ID' => [SheetRules::ID, [null, 2]],
]);
