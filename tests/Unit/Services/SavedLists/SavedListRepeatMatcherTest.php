<?php

use App\Services\SavedLists\SavedListRepeatMatcher;
use App\Services\SavedLists\SavedListVerdict;
use Tests\Support\SheetRules;

const REPEAT_ID_A = '900000001'; // @fake-pii
const REPEAT_ID_B = '900000019'; // @fake-pii

/**
 * @param  list<array{0: string, 1?: string|null, 2?: string}>  $rows  name, ID and the outcome before the repeats
 * @return list<string> `new`, `same:<row>`, or why the row waits
 */
function repeatAnswers(array $rows): array
{
    $verdicts = [];
    foreach ($rows as $at => $row) {
        $sheetRow = SheetRules::row($at + 1, $row[0], $row[1] ?? null);
        $verdicts[] = new SavedListVerdict($sheetRow, $row[2] ?? SavedListVerdict::ADD);
    }

    return array_map(fn (SavedListVerdict $verdict): string => match ($verdict->outcome) {
        SavedListVerdict::SAME => "same:{$verdict->sameAsRow}",
        SavedListVerdict::WAIT => (string) $verdict->reason?->value,
        default => $verdict->outcome,
    }, app(SavedListRepeatMatcher::class)->apply($verdicts));
}

it('adds a person only once', function (array $rows, array $expected) {
    expect(repeatAnswers($rows))->toBe($expected);
})->with([
    'nobody' => [[], []],
    'one row' => [[['نادر بسام الطويل']], ['new']],
    'the same ID and name' => [[['نادر بسام الطويل', REPEAT_ID_A], ['نادر بسام الطويل', REPEAT_ID_A]], ['new', 'same:1']],
    'the same ID and another name' => [[['نادر بسام الطويل', REPEAT_ID_A], ['وليد سالم حمدان', REPEAT_ID_A]], ['new', 'repeated_in_file']],
    'a third row compared with the first' => [
        [['نادر بسام الطويل', REPEAT_ID_A], ['وليد سالم حمدان', REPEAT_ID_A], ['نادر بسام الطويل', REPEAT_ID_A]],
        ['new', 'repeated_in_file', 'same:1'],
    ],
    'the same name without IDs' => [[['نادر بسام الطويل'], ['نادر بسام الطويل']], ['new', 'repeated_in_file']],
    'the same name with another ID' => [[['نادر بسام الطويل', REPEAT_ID_A], ['نادر بسام الطويل', REPEAT_ID_B]], ['new', 'repeated_in_file']],
    'the same words' => [[['محمد سالم النجار'], ['سالم محمد النجار']], ['new', 'repeated_in_file']],
    'one letter apart' => [[['محمد سالم علي النجار'], ['احمد سالم علي النجار']], ['new', 'repeated_in_file']],
    'a shorter name' => [[['محمد احمد سالم علي النجار'], ['محمد احمد سالم النجار']], ['new', 'repeated_in_file']],
    'first and last with the second name' => [[['محمد احمد سالم النجار'], ['محمد احمد وليد النجار']], ['new', 'repeated_in_file']],
    'first and last with another second name' => [[['محمد احمد سالم النجار'], ['محمد وليد نادر النجار']], ['new', 'new']],
    'other IDs and another first name' => [[['محمد سالم علي النجار', REPEAT_ID_A], ['احمد سالم علي النجار', REPEAT_ID_B]], ['new', 'new']],
    'one ID missing' => [[['محمد سالم علي النجار', REPEAT_ID_A], ['احمد سالم علي النجار']], ['new', 'repeated_in_file']],
    'other names' => [[['نادر بسام الطويل'], ['وليد سالم حمدان']], ['new', 'new']],
    'a waiting row does not count' => [[['نادر بسام الطويل', null, SavedListVerdict::WAIT], ['نادر بسام الطويل']], ['', 'new']],
]);
