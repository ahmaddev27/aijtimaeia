<?php

use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Services\SavedLists\SavedListStrayRowMatcher;
use App\Services\SavedLists\SavedListVerdict;
use App\Services\SheetCheck\SheetRow;
use App\Support\ArabicNormalizer;

/**
 * A row that says only its name, unless `$state` gives it more.
 *
 * @param  array<string, mixed>  $state  named arguments of SheetRow
 */
function strayRow(int $number, array $state = []): SheetRow
{
    $name = 'سامر خالد التجريبي';

    return new SheetRow(...$state + [
        'row' => $number,
        'serial' => null,
        'name' => $name,
        'key' => ArabicNormalizer::forSearch($name),
        'id' => null,
        'idText' => null,
        'idState' => SheetRow::ID_NONE,
    ]);
}

/** @param  array<string, mixed>  $state */
function strayMissing(int $number, array $state = []): SavedListVerdict
{
    return new SavedListVerdict(strayRow($number, $state), SavedListVerdict::WAIT, reason: SavedListWaitReason::NotInStructure);
}

/**
 * The verdicts of rows the structure lacks, numbered from 2.
 *
 * @param  list<array<string, mixed>>  $states
 * @return list<SavedListVerdict>
 */
function strayAdds(array $states): array
{
    return array_map(
        fn (int $at, array $state): SavedListVerdict => strayMissing($at + 2, $state),
        array_keys($states),
        $states,
    );
}

/**
 * @param  list<SavedListVerdict>  $verdicts
 * @return list<string> the reason of a waiting row, else the outcome
 */
function strayAnswers(array $verdicts): array
{
    return array_map(
        fn (SavedListVerdict $verdict): string => $verdict->reason?->value ?? $verdict->outcome,
        app(SavedListStrayRowMatcher::class)->apply($verdicts),
    );
}

it('leaves a list of names only as it is', function () {
    expect(strayAnswers(strayAdds([[], [], []])))->toBe(['not_in_structure', 'not_in_structure', 'not_in_structure']);
});

it('leaves the names behind the last fuller row waiting', function () {
    $verdicts = strayAdds([['date' => '2024-03-05'], ['date' => '2024-03-06'], [], []]);

    $applied = app(SavedListStrayRowMatcher::class)->apply($verdicts);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'not_in_structure', 'name_only', 'name_only'])
        ->and($applied[2]->outcome)->toBe(SavedListVerdict::WAIT)
        ->and($applied[2]->reason)->toBe(SavedListWaitReason::NameOnly)
        ->and($applied[2]->row)->toBe($verdicts[2]->row);
});

it('keeps the names between fuller rows of a list without numbers that is mostly names', function () {
    $verdicts = strayAdds([[], ['date' => '2024-03-05'], [], [], ['date' => '2024-03-06']]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'not_in_structure', 'not_in_structure', 'not_in_structure', 'not_in_structure']);
});

it('leaves a name waiting in the middle of a list that tells more of the others', function () {
    $verdicts = strayAdds([['date' => '2024-03-05'], [], ['date' => '2024-03-06']]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'name_only', 'not_in_structure']);
});

it('leaves numbered signers waiting below rows with data', function () {
    $verdicts = strayAdds([
        ['serial' => '1', 'date' => '2024-03-05'],
        ['serial' => '2', 'date' => '2024-03-06'],
        ['serial' => '3', 'date' => '2024-03-07'],
        ['serial' => '1'],
        ['serial' => '2'],
    ]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'not_in_structure', 'not_in_structure', 'name_only', 'name_only']);
});

it('adds the numbered names of a list that is mostly names', function () {
    $numbers = [['serial' => '2'], ['serial' => '3'], ['serial' => '4']];
    $verdicts = strayAdds([['serial' => '1', 'date' => '2024-03-05'], ...$numbers]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'not_in_structure', 'not_in_structure', 'not_in_structure']);
});

it('follows the order of the rows when exactly half of them are names only', function () {
    $verdicts = strayAdds([[], ['date' => '2024-03-05'], [], ['date' => '2024-03-06']]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'not_in_structure', 'not_in_structure', 'not_in_structure']);
});

it('leaves every name without data waiting in a numbered list', function () {
    $verdicts = strayAdds([['serial' => '1'], [], ['serial' => '2'], ['serial' => '3']]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'name_only', 'not_in_structure', 'not_in_structure']);
});

it('does not count a list as numbered when only half of its rows are', function () {
    $verdicts = strayAdds([['serial' => '1'], [], ['serial' => '2'], []]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'not_in_structure', 'not_in_structure', 'name_only']);
});

it('leaves at most twenty names at the end waiting', function (int $names, string $expected) {
    $verdicts = strayAdds([['date' => '2024-03-05'], ...array_fill(0, $names, [])]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', ...array_fill(0, $names, $expected)]);
})->with([
    'twenty' => [20, 'name_only'],
    'twenty one' => [21, 'not_in_structure'],
]);

it('takes a row for a name only whatever stands in it without data', function (array $state) {
    $verdicts = strayAdds([['date' => '2024-03-05'], $state]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'name_only']);
})->with([
    'a role in the task column' => [['taskText' => 'رئيس اللجنة']],
    'a serial without a digit' => [['serial' => '-']],
    'an ID cell without a digit' => [['idText' => 'لا يوجد', 'idState' => SheetRow::ID_UNUSABLE]],
    'a phone cell without a phone' => [['phoneText' => 'لا يوجد']],
]);

it('takes a row with data for more than a name', function (array $state) {
    $verdicts = strayAdds([['date' => '2024-03-05'], $state]);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'not_in_structure']);
})->with([
    'a phone' => [['phoneText' => '0590000001']], // @fake-pii
    'a second phone' => [['phoneSecondaryText' => '0590000002']], // @fake-pii
    'a date' => [['date' => '2024-03-06']],
    'a governorate' => [['governorateId' => 7]],
    'a sector' => [['sectorText' => 'الربيع']],
    'a region' => [['regionText' => 'الليمون']],
    'a gender' => [['genderText' => 'ذكر']],
    'an ID text' => [['idText' => '123', 'idState' => SheetRow::ID_UNUSABLE]],
]);

it('changes only the rows the structure lacks and keeps their order', function () {
    $verdicts = [
        ...strayAdds([['date' => '2024-03-05']]),
        new SavedListVerdict(strayRow(3), SavedListVerdict::LINK, personId: 5, source: SavedListLinkSource::Name),
        new SavedListVerdict(strayRow(4), SavedListVerdict::WAIT, reason: SavedListWaitReason::ShortName),
        strayMissing(5),
    ];

    $applied = app(SavedListStrayRowMatcher::class)->apply($verdicts);

    expect(strayAnswers($verdicts))->toBe(['not_in_structure', 'link', 'short_name', 'name_only'])
        ->and(array_slice($applied, 0, 3))->toEqual(array_slice($verdicts, 0, 3))
        ->and(array_map(fn (SavedListVerdict $verdict): int => $verdict->row->row, $applied))->toBe([2, 3, 4, 5]);
});

it('takes a list without rows', function () {
    expect(app(SavedListStrayRowMatcher::class)->apply([]))->toBe([]);
});
