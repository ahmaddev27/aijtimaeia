<?php

use App\Services\SavedLists\SavedListRepeatMatcher;
use Tests\Support\SheetRules;

const REPEAT_ID_A = '900000001'; // @fake-pii
const REPEAT_ID_B = '900000019'; // @fake-pii

/**
 * @param  list<array{0: string, 1?: string|null, 2?: string}>  $rows  name, ID and phone of the rows to be added
 * @return list<string> `new`, `same:<row>` or `doubt`
 */
function repeatAnswers(array $rows): array
{
    $read = [];
    foreach ($rows as $at => $row) {
        $read[$at + 1] = SheetRules::row($at + 1, $row[0], $row[1] ?? null, ['phoneText' => $row[2] ?? null]);
    }
    $groups = app(SavedListRepeatMatcher::class)->group($read);

    return array_values(array_map(
        fn (?int $first, int $at): string => match ($first) {
            null => 'doubt',
            $at => 'new',
            default => "same:{$first}",
        },
        $groups,
        array_keys($groups),
    ));
}

it('adds a person only once', function (array $rows, array $expected) {
    expect(repeatAnswers($rows))->toBe($expected);
})->with([
    'nobody' => [[], []],
    'one row' => [[['نادر بسام الطويل']], ['new']],
    'the same ID and name' => [[['نادر بسام الطويل', REPEAT_ID_A], ['نادر بسام الطويل', REPEAT_ID_A]], ['new', 'same:1']],
    'the same ID and another name' => [[['نادر بسام الطويل', REPEAT_ID_A], ['وليد سالم حمدان', REPEAT_ID_A]], ['new', 'doubt']],
    'a third row compared with the first' => [
        [['نادر بسام الطويل', REPEAT_ID_A], ['وليد سالم حمدان', REPEAT_ID_A], ['نادر بسام الطويل', REPEAT_ID_A]],
        ['new', 'doubt', 'same:1'],
    ],
    'the same name and nothing else' => [[['نادر بسام الطويل'], ['نادر بسام الطويل']], ['new', 'same:1']],
    'the same name and phone' => [[['نادر بسام الطويل', null, '0590000001'], ['نادر بسام الطويل', null, '0590000001']], ['new', 'same:1']], // @fake-pii
    'the same name with another phone' => [[['نادر بسام الطويل', null, '0590000001'], ['نادر بسام الطويل', null, '0590000002']], ['new', 'doubt']], // @fake-pii
    'the same name with another ID' => [[['نادر بسام الطويل', REPEAT_ID_A], ['نادر بسام الطويل', REPEAT_ID_B]], ['new', 'doubt']],
    'the same words' => [[['محمد سالم النجار'], ['سالم محمد النجار']], ['new', 'doubt']],
    'one letter apart' => [[['محمد سالم علي النجار'], ['احمد سالم علي النجار']], ['new', 'doubt']],
    'a shorter name' => [[['محمد احمد سالم علي النجار'], ['محمد احمد سالم النجار']], ['new', 'doubt']],
    'first and last with the second name' => [[['محمد احمد سالم النجار'], ['محمد احمد وليد النجار']], ['new', 'doubt']],
    'first and last with another second name' => [[['محمد احمد سالم النجار'], ['محمد وليد نادر النجار']], ['new', 'new']],
    'other IDs and another first name' => [[['محمد سالم علي النجار', REPEAT_ID_A], ['احمد سالم علي النجار', REPEAT_ID_B]], ['new', 'new']],
    'one ID missing' => [[['محمد سالم علي النجار', REPEAT_ID_A], ['احمد سالم علي النجار']], ['new', 'doubt']],
    'other names' => [[['نادر بسام الطويل'], ['وليد سالم حمدان']], ['new', 'new']],
]);

it('compares the phones of both cells', function () {
    $name = 'نادر بسام الطويل';
    $rows = [
        1 => SheetRules::row(1, $name, null, ['phoneText' => '0590000001']), // @fake-pii
        2 => SheetRules::row(2, $name, null, ['phoneSecondaryText' => '0590000001']), // @fake-pii
        3 => SheetRules::row(3, $name, null, ['phoneSecondaryText' => '0590000002']), // @fake-pii
    ];

    expect(app(SavedListRepeatMatcher::class)->group($rows))->toBe([1 => 1, 2 => 1, 3 => null]);
});
