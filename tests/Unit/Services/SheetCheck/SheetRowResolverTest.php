<?php

use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckReason;
use App\Enums\SheetCheckStatus;
use App\Services\SheetCheck\SheetEntity;
use App\Services\SheetCheck\SheetKnownEntity;
use App\Services\SheetCheck\SheetPeople;
use App\Services\SheetCheck\SheetReceipt;
use App\Services\SheetCheck\SheetRow;
use App\Services\SheetCheck\SheetRowResolver;
use App\Services\SheetCheck\SheetRowResult;
use App\Support\ArabicNormalizer;

// Every branch of the matching rules, with hand-built people and invented names and IDs.

/** @param  array<string, mixed>  $state */
function resolverPerson(int $id, string $name, bool $paid = false, array $state = []): SheetKnownEntity
{
    $receipts = $paid ? [new SheetReceipt(SheetReceipt::STUDY, $id, "{$id}/2026", '2026-03-05', '100.00', 'USD')] : [];
    $entity = new SheetEntity(
        $state['ref'] ?? "p:{$id}",
        $name,
        null,
        $state['governorate'] ?? null,
        $id,
        receipts: $state['receipts'] ?? $receipts,
        pending: $state['pending'] ?? false,
        hiddenReceipt: $state['hidden'] ?? false,
        offerable: $state['offerable'] ?? true,
    );
    $keys = fn (array $names): array => array_map(ArabicNormalizer::forSearch(...), $names);

    return new SheetKnownEntity($entity, $keys([$name, ...($state['others'] ?? [])]), $keys($state['frozen'] ?? []));
}

/** @param  array<string, mixed>  $state */
function resolverRow(int $row, ?string $name, ?string $id = null, array $state = []): SheetRow
{
    return new SheetRow(
        $row,
        null,
        $name,
        ArabicNormalizer::forSearch($name),
        $id,
        $id,
        $state['idState'] ?? ($id === null ? SheetRow::ID_NONE : SheetRow::ID_VALID),
        $state['governorate'] ?? null,
        $state['amount'] ?? null,
        $state['currency'] ?? null,
        $state['date'] ?? null,
    );
}

/**
 * Every person is related to every name, so the rules alone decide who matters.
 *
 * @param  list<SheetRow>  $rows
 * @param  list<SheetKnownEntity>  $known
 * @param  array<string, list<string>>  $holders
 * @param  array<string, list<string>>  $frozenIds
 * @param  array<int, array{ref: string, token: string}>  $choices
 * @return list<SheetRowResult>
 */
function resolveSheet(array $rows, array $known, array $holders = [], array $frozenIds = [], array $choices = []): array
{
    $byRef = [];
    foreach ($known as $person) {
        $byRef[$person->entity->ref] = $person;
    }

    $keys = [...array_map(fn (SheetRow $row): string => $row->key, $rows), ...array_map(fn (SheetKnownEntity $person): string => $person->current(), $known)];
    $related = array_fill_keys(array_filter($keys), array_keys($byRef));

    return app(SheetRowResolver::class)->resolve($rows, new SheetPeople($byRef, $related, $holders, $frozenIds), $choices);
}

function resolverNotes(SheetRowResult $result): array
{
    return array_map(fn (array $note): SheetCheckNote => $note['note'], $result->notes);
}

function resolverRefs(SheetRowResult $result): array
{
    return array_map(fn (array $candidate): string => $candidate['entity']->ref, $result->candidates);
}

const RESOLVER_ID = '900000001'; // @fake-pii

it('A: ties a row to the holder of its ID', function (?string $name) {
    $result = resolveSheet([resolverRow(2, $name, RESOLVER_ID)], [resolverPerson(1, 'محمد احمد الخطيب', true)], [RESOLVER_ID => ['p:1']])[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)
        ->and($result->matchedBy)->toBe(SheetRowResult::BY_ID)
        ->and($result->person?->ref)->toBe('p:1')
        ->and($result->candidates)->toBe([]);
})->with(['the same name' => 'محمد احمد الخطيب', 'a shorter name' => 'محمد الخطيب', 'no name' => null]);

it('A: ties on the first and last name and says the name differs', function () {
    $result = resolveSheet([resolverRow(2, 'محمد سالم النجار', RESOLVER_ID)], [resolverPerson(1, 'محمد احمد علي النجار')], [RESOLVER_ID => ['p:1']])[0];

    expect($result->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($result->reason)->toBe(SheetCheckReason::NoStudy)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::NameDiffers]);
});

it('A: asks when the ID belongs to a stranger with the same first and father name', function () {
    $result = resolveSheet(
        [resolverRow(2, 'محمد احمد علي الخطيب', RESOLVER_ID)],
        [resolverPerson(1, 'محمد احمد سالم النجار', true), resolverPerson(2, 'محمد احمد علي الخطيب')],
        [RESOLVER_ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and(resolverNotes($result))->toBe([SheetCheckNote::IdNameConflict])
        ->and(resolverRefs($result))->toBe(['p:1', 'p:2']);
});

dataset('relatives', [
    'a brother' => ['محمد سالم وليد النجار', 'احمد سالم وليد النجار'],
    'the father' => ['سالم وليد النجار', 'محمد سالم وليد النجار'],
    'a cousin' => ['محمد سالم وليد النجار', 'محمد خالد سمير النجار'],
]);

it('A: asks when the ID is a relative\'s and somebody else has the name of the row', function (string $name, string $holder) {
    $result = resolveSheet(
        [resolverRow(2, $name, RESOLVER_ID)],
        [resolverPerson(1, $holder, true), resolverPerson(2, $name)],
        [RESOLVER_ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::IdNameConflict])
        ->and(resolverRefs($result))->toBe(['p:1', 'p:2']);
})->with('relatives');

it('A: believes the ID and says the name differs when nobody else has the name of the row', function (string $name, string $holder) {
    $result = resolveSheet([resolverRow(2, $name, RESOLVER_ID)], [resolverPerson(1, $holder, true)], [RESOLVER_ID => ['p:1']])[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)
        ->and($result->matchedBy)->toBe(SheetRowResult::BY_ID)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::NameDiffers]);
})->with('relatives');

it('A: asks when the ID is a cousin\'s and the name of the row is a shorter form of somebody else\'s', function () {
    $result = resolveSheet(
        [resolverRow(2, 'محمد سالم وليد النجار', RESOLVER_ID)],
        [resolverPerson(1, 'محمد خالد سمير النجار', true), resolverPerson(2, 'محمد سالم وليد احمد النجار')],
        [RESOLVER_ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::IdNameConflict])
        ->and(resolverRefs($result))->toBe(['p:1', 'p:2']);
});

it('A: asks when two people hold the ID', function () {
    $result = resolveSheet(
        [resolverRow(2, 'محمد احمد الخطيب', RESOLVER_ID)],
        [resolverPerson(1, 'محمد احمد الخطيب'), resolverPerson(2, 'سالم وليد حداد')],
        [RESOLVER_ID => ['p:1', 'p:2']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)->and(resolverRefs($result))->toBe(['p:1', 'p:2']);
});

it('A: asks about another paid person with the name of an unpaid holder', function (?string $name) {
    $result = resolveSheet(
        [resolverRow(2, $name, RESOLVER_ID)],
        [resolverPerson(1, 'محمد احمد الخطيب'), resolverPerson(2, 'محمد احمد خطيب', true)],
        [RESOLVER_ID => ['p:1']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(resolverNotes($result))->toContain(SheetCheckNote::RecipientSimilar)
        ->and(resolverRefs($result))->toBe(['p:2', 'p:1']);
})->with(['a row with a name' => 'محمد احمد الخطيب', 'a row with the ID only' => null]);

it('A: asks about a paid record that was frozen with the ID', function () {
    $result = resolveSheet(
        [resolverRow(2, 'محمد احمد الخطيب', RESOLVER_ID)],
        [resolverPerson(1, 'محمد احمد الخطيب'), resolverPerson(2, 'سالم وليد حداد', true)],
        [RESOLVER_ID => ['p:1']],
        [RESOLVER_ID => ['p:2']],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)->and(resolverRefs($result))->toBe(['p:2', 'p:1']);
});

it('B: ties the only holder of a name and says why not received', function () {
    $result = resolveSheet([resolverRow(2, 'محمد احمد الخطيب', RESOLVER_ID)], [resolverPerson(1, 'محمد احمد الخطيب', state: ['pending' => true])])[0];

    expect($result->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($result->reason)->toBe(SheetCheckReason::Pending)
        ->and($result->matchedBy)->toBe(SheetRowResult::BY_NAME)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::IdUnknown]);
});

it('B: says when only a kept spelling fits', function () {
    $person = resolverPerson(1, 'محمد احمد الخطيب', true, ['others' => ['محمد احمد المصري']]);
    $result = resolveSheet([resolverRow(2, 'محمد احمد المصري')], [$person])[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)->and(resolverNotes($result))->toBe([SheetCheckNote::OtherSpelling]);
});

it('B: asks before «لم يستلم» when a paid person could be meant', function (string $paidName, array $state) {
    $result = resolveSheet(
        [resolverRow(2, 'محمد احمد الخطيب')],
        [resolverPerson(1, 'محمد احمد الخطيب'), resolverPerson(2, $paidName, true, $state)],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::RecipientSimilar])
        ->and(resolverRefs($result))->toBe(['p:2', 'p:1']);
})->with([
    'other words order' => ['الخطيب محمد احمد', []],
    'a longer name' => ['محمد احمد علي الخطيب', []],
    'one letter in a later word' => ['محمد احمد الخطيبي', []],
    'the name at the time of payment' => ['سالم وليد حداد', ['frozen' => ['محمد احمد الخطيب']]],
]);

it('B: never ties brothers to each other', function (string $mine, string $brother) {
    $unpaid = resolveSheet([resolverRow(2, $mine)], [resolverPerson(1, $mine), resolverPerson(2, $brother, true)])[0];
    $alone = resolveSheet([resolverRow(2, $mine)], [resolverPerson(2, $brother, true)])[0];

    expect($unpaid->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($unpaid->person?->ref)->toBe('p:1')
        ->and($alone->status)->toBe(SheetCheckStatus::Review)
        ->and($alone->person)->toBeNull();
})->with([
    ['احمد سالم النجار', 'محمد سالم النجار'],
    ['حسن سالم النجار', 'حسين سالم النجار'],
]);

it('B: tells several holders apart by the governorate', function () {
    $result = resolveSheet(
        [resolverRow(2, 'محمد احمد الخطيب', state: ['governorate' => 2])],
        [resolverPerson(1, 'محمد احمد الخطيب', state: ['governorate' => 1]), resolverPerson(2, 'محمد احمد الخطيب', state: ['governorate' => 2])],
    )[0];

    expect($result->person?->ref)->toBe('p:2')
        ->and($result->status)->toBe(SheetCheckStatus::NotReceived)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::GovernorateUsed]);
});

it('B: asks which of several holders when one of them was paid', function () {
    $result = resolveSheet(
        [resolverRow(2, 'محمد احمد الخطيب', state: ['governorate' => 1])],
        [resolverPerson(1, 'محمد احمد الخطيب', state: ['governorate' => 1]), resolverPerson(2, 'محمد احمد الخطيب', true, ['governorate' => 2])],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::SameNameSeveral])
        ->and(resolverRefs($result))->toBe(['p:2', 'p:1']);
});

it('B: asks about a similar paid person when several holders of a name were not paid', function () {
    $result = resolveSheet(
        [resolverRow(2, 'محمد احمد الخطيب')],
        [resolverPerson(1, 'محمد احمد الخطيب'), resolverPerson(2, 'محمد احمد الخطيب'), resolverPerson(3, 'محمد احمد علي الخطيب', true)],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::RecipientSimilar])
        ->and(resolverRefs($result))->toBe(['p:3', 'p:1', 'p:2']);
});

it('B: says not received when none of several holders was paid', function () {
    $result = resolveSheet(
        [resolverRow(2, 'محمد احمد الخطيب')],
        [resolverPerson(1, 'محمد احمد الخطيب'), resolverPerson(2, 'محمد احمد الخطيب', state: ['pending' => true])],
    )[0];

    expect($result->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($result->person)->toBeNull()
        ->and($result->reason)->toBe(SheetCheckReason::Pending)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::SameNameNone]);
});

it('B: answers a name nobody has exactly', function (
    ?string $name,
    ?string $known,
    bool $paid,
    SheetCheckStatus $status,
    ?SheetCheckReason $reason,
    array $notes,
) {
    $result = resolveSheet([resolverRow(2, $name)], $known === null ? [] : [resolverPerson(1, $known, $paid)])[0];

    expect($result->status)->toBe($status)->and($result->reason)->toBe($reason)->and(resolverNotes($result))->toBe($notes);
})->with([
    'a paid near name' => ['سليم رائد العطار', 'سليم رائد فواد العطار', true, SheetCheckStatus::Review, null, [SheetCheckNote::NearNames]],
    '«ابو» with another number of words' => ['محمد احمد شمالي', 'محمد احمد علي ابو شمالي', true, SheetCheckStatus::Review, null, [SheetCheckNote::NearNames]],
    '«ال» with another number of words' => ['محمد احمد خطيب', 'محمد احمد علي الخطيب', true, SheetCheckStatus::Review, null, [SheetCheckNote::NearNames]],
    'a paid similar name' => ['ماجد وليد سامر نصار', 'ماجد وليد سامر حداد', true, SheetCheckStatus::Review, null, [SheetCheckNote::RecipientSimilar]],
    'an unpaid near name' => ['خالد سمير حمدان', 'خالد سمير يوسف حمدان', false, SheetCheckStatus::NotReceived, SheetCheckReason::NearOnly, []],
    'an unpaid similar name' => ['ماجد وليد سامر نصار', 'ماجد وليد سامر حداد', false, SheetCheckStatus::NotFound, SheetCheckReason::NotRegistered, []],
    'nobody' => ['نادر بسام الطويل', null, false, SheetCheckStatus::NotFound, SheetCheckReason::NotRegistered, []],
    'one word' => ['نادر', null, false, SheetCheckStatus::Review, null, [SheetCheckNote::IncompleteName]],
    'no name' => [null, null, false, SheetCheckStatus::Review, null, [SheetCheckNote::NoIdentity]],
]);

it('B: answers a valid ID without a name that nobody holds', function () {
    $result = resolveSheet([resolverRow(2, null, RESOLVER_ID)], [])[0];

    expect($result->status)->toBe(SheetCheckStatus::NotFound)
        ->and($result->reason)->toBe(SheetCheckReason::NotRegistered)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::IdUnknown]);
});

it('C: asks, and shows nothing, when the paid person may not be seen', function (string $known) {
    $hidden = resolverPerson(1, $known, state: ['ref' => 'e:1', 'hidden' => true, 'offerable' => false]);
    $result = resolveSheet([resolverRow(2, 'محمد احمد الخطيب')], [$hidden])[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and($result->person)->toBeNull()
        ->and($result->candidates)->toBe([])
        ->and(resolverNotes($result))->toBe([SheetCheckNote::HiddenRecord]);
})->with(['the same name' => 'محمد احمد الخطيب', 'a near name' => 'محمد احمد علي الخطيب']);

it('C: asks when the tied person has only a hidden payment, and counts a visible one', function () {
    $rows = [resolverRow(2, 'محمد احمد الخطيب')];
    $only = resolveSheet($rows, [resolverPerson(1, 'محمد احمد الخطيب', state: ['hidden' => true])])[0];
    $more = resolveSheet($rows, [resolverPerson(1, 'محمد احمد الخطيب', true, ['hidden' => true])])[0];

    expect($only->status)->toBe(SheetCheckStatus::Review)
        ->and(resolverNotes($only))->toBe([SheetCheckNote::HiddenRecord])
        ->and($more->status)->toBe(SheetCheckStatus::Received)
        ->and(resolverNotes($more))->toBe([SheetCheckNote::HiddenMore]);
});

it('E: applies a choice only while its list is the same', function () {
    $rows = [resolverRow(2, 'محمد احمد الخطيب')];
    $known = [resolverPerson(1, 'محمد احمد الخطيب'), resolverPerson(2, 'محمد احمد الخطيب', true)];
    $token = (string) resolveSheet($rows, $known)[0]->choiceToken;

    $chosen = resolveSheet($rows, $known, choices: [2 => ['ref' => 'p:1', 'token' => $token]])[0];
    $nobody = resolveSheet($rows, $known, choices: [2 => ['ref' => 'none', 'token' => $token]])[0];
    $stale = resolveSheet($rows, $known, choices: [2 => ['ref' => 'p:1', 'token' => str_repeat('0', 16)]])[0];

    expect($token)->toMatch('/^[0-9a-f]{16}$/')
        ->and($chosen->status)->toBe(SheetCheckStatus::NotReceived)
        ->and($chosen->matchedBy)->toBe(SheetRowResult::BY_CHOICE)
        ->and(resolverNotes($chosen))->toBe([SheetCheckNote::ChosenByUser])
        ->and($nobody->status)->toBe(SheetCheckStatus::NotFound)
        ->and(resolverNotes($nobody))->toBe([SheetCheckNote::ChosenNone])
        ->and($stale->status)->toBe(SheetCheckStatus::Review)
        ->and(resolverNotes($stale))->toContain(SheetCheckNote::ChoiceStale);
});

it('E: keeps asking about a hidden payment after «none of them»', function () {
    $rows = [resolverRow(2, 'محمد احمد الخطيب')];
    $known = [
        resolverPerson(1, 'محمد احمد الخطيب'),
        resolverPerson(2, 'محمد احمد الخطيب', true),
        resolverPerson(3, 'محمد احمد الخطيب', state: ['ref' => 'e:3', 'hidden' => true, 'offerable' => false]),
    ];
    $token = (string) resolveSheet($rows, $known)[0]->choiceToken;
    $result = resolveSheet($rows, $known, choices: [2 => ['ref' => 'none', 'token' => $token]])[0];

    expect($result->status)->toBe(SheetCheckStatus::Review)
        ->and(resolverNotes($result))->toBe([SheetCheckNote::HiddenRecord, SheetCheckNote::ChosenNone]);
});

it('F: counts a repeated row once and lists the other rows', function () {
    $rows = [resolverRow(2, 'محمد احمد الخطيب'), resolverRow(3, 'محمد احمد الخطيب'), resolverRow(4, 'نادر بسام الطويل'), resolverRow(5, 'نادر بسام الطويل')];
    $results = resolveSheet($rows, [resolverPerson(1, 'محمد احمد الخطيب', true)]);

    expect(array_map(fn (SheetRowResult $result): ?int => $result->duplicateOf, $results))->toBe([null, 2, null, 4])
        ->and($results[0]->duplicateRows)->toBe([3])
        ->and($results[0]->has(SheetCheckNote::Duplicate))->toBeTrue()
        ->and($results[2]->duplicateRows)->toBe([5]);
});

it('F: asks about two rows with one registered namesake', function () {
    $rows = [
        resolverRow(2, 'محمد احمد الخطيب', state: ['governorate' => 1]),
        resolverRow(3, 'محمد احمد الخطيب', state: ['governorate' => 2]),
    ];
    $results = resolveSheet($rows, [resolverPerson(1, 'محمد احمد الخطيب', true)]);

    expect($results[0]->status)->toBe(SheetCheckStatus::Received)
        ->and($results[1]->status)->toBe(SheetCheckStatus::Review)
        ->and($results[1]->duplicateOf)->toBeNull()
        ->and(resolverNotes($results[1]))->toBe([SheetCheckNote::SamePersonTwice])
        ->and(resolverRefs($results[1]))->toBe(['p:1']);
});

it('F: counts one ID with a shorter form of the name once', function () {
    $rows = [resolverRow(2, 'محمد احمد الخطيب', RESOLVER_ID), resolverRow(3, 'محمد الخطيب', RESOLVER_ID)];
    $results = resolveSheet($rows, [resolverPerson(1, 'محمد احمد الخطيب', true)], [RESOLVER_ID => ['p:1']]);

    expect($results[1]->duplicateOf)->toBe(2)->and($results[0]->duplicateRows)->toBe([3]);
});

it('F: asks when the ID of a counted row stands beside a brother\'s name', function () {
    $rows = [resolverRow(2, 'محمد سالم وليد النجار', RESOLVER_ID), resolverRow(3, 'احمد سالم وليد النجار', RESOLVER_ID)];
    $results = resolveSheet($rows, [resolverPerson(1, 'محمد سالم وليد النجار', true)], [RESOLVER_ID => ['p:1']]);

    expect($results[0]->status)->toBe(SheetCheckStatus::Received)
        ->and($results[1]->status)->toBe(SheetCheckStatus::Review)
        ->and($results[1]->duplicateOf)->toBeNull()
        ->and(resolverNotes($results[1]))->toBe([SheetCheckNote::SamePersonTwice])
        ->and(resolverRefs($results[1]))->toBe(['p:1']);
});

it('F: counts a person the user chose for a second row once', function () {
    $rows = [resolverRow(2, 'محمد احمد الخطيب', RESOLVER_ID), resolverRow(3, 'محمد احمد الخطيب')];
    $known = [resolverPerson(1, 'محمد احمد الخطيب', true), resolverPerson(2, 'محمد احمد الخطيب')];
    $holders = [RESOLVER_ID => ['p:1']];
    $token = (string) resolveSheet($rows, $known, $holders)[1]->choiceToken;
    $results = resolveSheet($rows, $known, $holders, choices: [3 => ['ref' => 'p:1', 'token' => $token]]);

    expect($results[1]->person?->ref)->toBe('p:1')
        ->and($results[1]->duplicateOf)->toBe(2)
        ->and($results[0]->duplicateRows)->toBe([3]);
});

it('F: takes one unknown ID beside different names for different people', function () {
    $rows = [
        resolverRow(2, 'نادر بسام سمير الطويل', RESOLVER_ID),
        resolverRow(3, 'نادر بسام الطويل', RESOLVER_ID),
        resolverRow(4, 'هاني فادي حداد', RESOLVER_ID),
        resolverRow(5, null, RESOLVER_ID),
    ];
    $results = resolveSheet($rows, []);

    expect(array_map(fn (SheetRowResult $result): ?int => $result->duplicateOf, $results))->toBe([null, 2, null, 2])
        ->and($results[2]->status)->toBe(SheetCheckStatus::NotFound);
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
    $row = resolverRow(2, 'محمد احمد الخطيب', state: ['amount' => $amount, 'currency' => $currency, 'date' => $date]);
    $result = resolveSheet([$row], [resolverPerson(1, 'محمد احمد الخطيب', state: ['receipts' => $receipts])])[0];

    expect($result->status)->toBe(SheetCheckStatus::Received)->and(resolverNotes($result))->toBe($notes);
})->with([
    'one receipt' => ['100', null, '2026-03-05', []],
    'the sum of a currency' => ['150.50', 'USD', '2026-04-05', []],
    'another currency' => ['100', 'ILS', '2026-03-05', [SheetCheckNote::AmountDiffers]],
    'another amount and day' => ['75', null, '2026-01-01', [SheetCheckNote::AmountDiffers, SheetCheckNote::DateDiffers]],
]);
