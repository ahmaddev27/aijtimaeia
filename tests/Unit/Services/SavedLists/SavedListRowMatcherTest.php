<?php

use App\Services\SavedLists\SavedListRowMatcher;
use App\Services\SavedLists\SavedListVerdict;
use App\Support\ArabicNormalizer;
use Tests\Support\SheetRules;

const LIST_ID_A = '900000001'; // @fake-pii
const LIST_ID_B = '900000019'; // @fake-pii
const LIST_ID_C = '900000027'; // @fake-pii
const LIST_PHONE = '0590000001'; // @fake-pii
const LIST_OTHER_PHONE = '0590000002'; // @fake-pii
const LIST_FULL = 'محمد احمد سالم النجار';
const LIST_LONGER = 'محمد احمد سالم علي النجار';

/**
 * The people are numbered from 1 in the order given: `p:` of the registry unless `ref` says otherwise. An ID of a
 * person makes them its holder; `frozen_id` is one only their paid records hold.
 *
 * @param  list<array<string, mixed>>  $registry
 * @param  array<string, mixed>  $row
 */
function savedAnswer(array $registry, array $row): string
{
    $known = $holders = $frozenIds = $phones = [];
    foreach ($registry as $at => $spec) {
        $id = $at + 1;
        $person = SheetRules::person($id, $spec['name'], $spec['paid'] ?? false, [
            'ref' => ($spec['outside'] ?? false) ? "e:{$id}" : "p:{$id}",
            'nationalId' => $spec['id'] ?? null,
            'governorate' => $spec['governorate'] ?? null,
            'deleted' => $spec['deleted'] ?? false,
            'frozen' => $spec['frozen'] ?? [],
        ]);
        $known[] = $person;
        isset($spec['id']) && $holders[$spec['id']][] = $person->entity->ref;
        isset($spec['frozen_id']) && $frozenIds[$spec['frozen_id']][] = $person->entity->ref;
        isset($spec['phone']) && $phones[$id] = [$spec['phone']];
    }

    $sheetRow = SheetRules::row(2, $row['name'] ?? null, $row['id'] ?? null, $row);
    $people = SheetRules::people([$sheetRow], $known, $holders, $frozenIds, [$sheetRow->key => $row['more'] ?? 0]);
    $deleted = array_fill_keys(array_map(ArabicNormalizer::forSearch(...), $row['deleted_names'] ?? []), true);
    $verdict = app(SavedListRowMatcher::class)->match($sheetRow, $people, $phones, $deleted);

    return match ($verdict->outcome) {
        SavedListVerdict::LINK => "link:{$verdict->source?->value}:{$verdict->personId}",
        SavedListVerdict::WAIT => (string) $verdict->reason?->value,
        default => $verdict->outcome,
    };
}

it('answers the examples of the rules', function (array $registry, array $row, string $expected) {
    expect(savedAnswer($registry, $row))->toBe($expected);
})->with([
    'another first name without IDs' => [[['name' => 'محمد سالم علي النجار']], ['name' => 'احمد سالم علي النجار'], 'possible_same'],
    'another first name and another ID' => [[['name' => 'محمد سالم علي النجار', 'id' => LIST_ID_A]], ['name' => 'احمد سالم علي النجار', 'id' => LIST_ID_B], 'not_in_structure'],
    'a different first name' => [[['name' => 'محمد سالم علي النجار']], ['name' => 'وليد سالم علي النجار'], 'not_in_structure'],
    'the first two names swapped' => [[['name' => 'احمد محمد سالم النجار', 'id' => LIST_ID_A]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'id_other_name'],
    'another second name' => [[['name' => 'محمد محمد سالم النجار', 'id' => LIST_ID_A]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'id_other_name'],
    'the same name and ID' => [[['name' => LIST_FULL, 'id' => LIST_ID_A]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'link:id:1'],
    'a longer name that nobody has exactly' => [[['name' => LIST_LONGER, 'id' => LIST_ID_A]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'link:id:1'],
    'a longer name while another has it exactly' => [[['name' => LIST_LONGER, 'id' => LIST_ID_A], ['name' => LIST_FULL]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'link:id:1'],
    'two namesakes and another governorate' => [[['name' => LIST_FULL, 'id' => LIST_ID_A, 'governorate' => 1], ['name' => LIST_FULL]], ['name' => LIST_FULL, 'id' => LIST_ID_A, 'governorate' => 2], 'link:id:1'],
    'a cousin order with another ID' => [[['name' => 'سالم محمد النجار', 'id' => LIST_ID_A]], ['name' => 'محمد سالم النجار', 'id' => LIST_ID_B], 'not_in_structure'],
    'a cousin order without IDs' => [[['name' => 'سالم محمد النجار']], ['name' => 'محمد سالم النجار'], 'possible_same'],
    'the same name with another ID' => [[['name' => LIST_FULL, 'id' => LIST_ID_A]], ['name' => LIST_FULL, 'id' => LIST_ID_B], 'possible_same'],
    'the same name and the ID of the living one' => [[['name' => LIST_FULL, 'id' => LIST_ID_A]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'link:id:1'],
    'the same name and phone' => [[['name' => LIST_FULL, 'phone' => LIST_PHONE]], ['name' => LIST_FULL, 'phoneText' => LIST_PHONE], 'link:name:1'],
    'two words nobody has' => [[], ['name' => 'نادر الطويل'], 'short_name'],
    'an ID of somebody else' => [[['name' => 'وليد حمدان', 'id' => LIST_ID_A]], ['name' => 'نادر بسام الطويل', 'id' => LIST_ID_A], 'id_other_name'],
    'near names left out' => [[], ['name' => LIST_FULL, 'more' => 290], 'possible_same'],
    'a new name' => [[], ['name' => 'نادر بسام الطويل', 'id' => LIST_ID_A], 'not_in_structure'],
    'a name that was cut' => [[], ['name' => str_repeat('نادر ', 40).'الطويل'], 'name_cut'],
    'a new name with a date that was not read' => [[], ['name' => 'نادر بسام الطويل', 'dateText' => '2024'], 'not_in_structure'],
    'a word that only holds «غير»' => [[], ['name' => 'نادر الصغير الطويل'], 'not_in_structure'],
    'a name that begins with «أم»' => [[], ['name' => 'أم كلثوم سالم المثال'], 'not_in_structure'],
    'a family name «الشهيد» at the end' => [[], ['name' => 'سامر خالد الشهيد'], 'not_in_structure'],
    'an unknown name that the holder of the ID has' => [[['name' => 'شهيد مجهول الهوية', 'id' => LIST_ID_A]], ['name' => 'شهيد مجهول الهوية', 'id' => LIST_ID_A], 'link:id:1'],
]);

it('says why a row waits', function (array $registry, array $row, string $expected) {
    expect(savedAnswer($registry, $row))->toBe($expected);
})->with([
    'no name' => [[], ['id' => LIST_ID_A], 'no_name'],
    'bad check digit' => [[], ['name' => LIST_FULL, 'id' => LIST_ID_A, 'idState' => 'bad_check'], 'bad_id'],
    'unusable ID' => [[], ['name' => LIST_FULL, 'idState' => 'unusable'], 'bad_id'],
    'two records with the ID' => [[['name' => LIST_FULL, 'id' => LIST_ID_A], ['name' => LIST_FULL, 'id' => LIST_ID_A]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'id_shared'],
    'a deleted holder' => [[['name' => LIST_FULL, 'id' => LIST_ID_A, 'deleted' => true]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'id_deleted'],
    'a holder outside the registry' => [[['name' => LIST_FULL, 'id' => LIST_ID_A, 'outside' => true]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'needs_check'],
    'an ID only in paid records' => [[['name' => 'وليد حمدان', 'frozen_id' => LIST_ID_A, 'paid' => true]], ['name' => LIST_FULL, 'id' => LIST_ID_A], 'id_other_name'],
    'only a name outside the registry' => [[['name' => LIST_FULL, 'outside' => true]], ['name' => LIST_FULL], 'needs_check'],
    'two with the name' => [[['name' => LIST_FULL], ['name' => LIST_FULL]], ['name' => LIST_FULL], 'namesake'],
    'a deleted record with the name' => [[], ['name' => LIST_FULL, 'deleted_names' => [LIST_FULL]], 'deleted_same_name'],
    'a name in paid records' => [[['name' => 'وليد حمدان', 'frozen' => [LIST_FULL], 'paid' => true]], ['name' => LIST_FULL], 'possible_same'],
    'a similar recipient with the same start' => [[['name' => 'محمد احمد سالم الخطيب', 'paid' => true]], ['name' => LIST_FULL], 'possible_same'],
    'a similar person who was not paid' => [[['name' => 'محمد احمد وليد الخطيب']], ['name' => LIST_FULL], 'not_in_structure'],
    'same first and last with the second name' => [[['name' => 'محمد احمد وليد النجار']], ['name' => LIST_FULL], 'possible_same'],
    'same first and last with another second name' => [[['name' => 'محمد وليد نادر النجار']], ['name' => LIST_FULL], 'not_in_structure'],
    'a name with a digit' => [[], ['name' => 'شهر يناير 2024'], 'needs_check'],
    'two words with a digit' => [[], ['name' => 'دفعة 2'], 'needs_check'],
    'a name with a colon' => [[], ['name' => 'ملاحظة: يصرف بعد العيد'], 'needs_check'],
    'an unknown martyr' => [[], ['name' => 'شهيد مجهول الهوية'], 'needs_check'],
    'a name that says it is not known' => [[], ['name' => 'غير معروف الاسم الكامل'], 'needs_check'],
    'a relative without a name' => [[], ['name' => 'زوجة سامر خالد التجريبي'], 'needs_check'],
    'somebody not recognised' => [[], ['name' => 'لم يتم التعرف عليه'], 'needs_check'],
    'no name in words' => [[], ['name' => 'لا يوجد اسم'], 'needs_check'],
    'the family of a martyr' => [[], ['name' => 'أسرة الشهيد نادر الطويل'], 'needs_check'],
    'the mother of a martyr' => [[], ['name' => 'أم الشهيد نادر الطويل'], 'needs_check'],
    'the brother of a martyr' => [[], ['name' => 'شقيق الشهيد نادر الطويل'], 'needs_check'],
    'the heirs of a martyr' => [[], ['name' => 'ورثة الشهيد نادر الطويل'], 'needs_check'],
    'a wife and children' => [[], ['name' => 'زوجته وأطفاله الثلاثة'], 'needs_check'],
]);

it('ties the one holder of a sound ID whose name fits, whoever else has the name', function (array $holder, array $row) {
    $holder += ['name' => LIST_FULL, 'id' => LIST_ID_A];
    $row += ['name' => LIST_FULL, 'id' => LIST_ID_A];

    expect(savedAnswer([$holder, ['name' => LIST_FULL]], $row))->toBe('link:id:1');
})->with([
    'nothing on either side' => [[], []],
    'another governorate' => [['governorate' => 1], ['governorate' => 2]],
    'another phone' => [['phone' => LIST_PHONE], ['phoneText' => LIST_OTHER_PHONE]],
]);

it('ties by the full name the one person who has exactly it', function (array $registry, array $row, string $expected) {
    $row += ['name' => LIST_FULL, 'phoneText' => LIST_PHONE];

    expect(savedAnswer($registry, $row))->toBe($expected);
})->with([
    'nobody' => [[], [], 'not_in_structure'],
    'one' => [[['name' => LIST_FULL, 'phone' => LIST_PHONE]], [], 'link:name:1'],
    'another phone' => [[['name' => LIST_FULL, 'phone' => LIST_PHONE]], ['phoneText' => LIST_OTHER_PHONE], 'link:name:1'],
    'no phone on the row' => [[['name' => LIST_FULL, 'phone' => LIST_PHONE]], ['phoneText' => null], 'link:name:1'],
    'no phone on the person' => [[['name' => LIST_FULL]], [], 'link:name:1'],
    'no ID on the person' => [[['name' => LIST_FULL]], ['id' => LIST_ID_B], 'link:name:1'],
    'a wrong ID on the row' => [[['name' => LIST_FULL, 'id' => LIST_ID_A]], ['id' => LIST_ID_C, 'idState' => 'bad_check'], 'link:name:1'],
    'another ID' => [[['name' => LIST_FULL, 'id' => LIST_ID_A]], ['id' => LIST_ID_B], 'possible_same'],
    'the ID in other hands' => [[['name' => LIST_FULL], ['name' => 'وليد حمدان', 'id' => LIST_ID_B]], ['id' => LIST_ID_B], 'id_other_name'],
    'two and no phone tells' => [[['name' => LIST_FULL, 'phone' => LIST_PHONE], ['name' => LIST_FULL, 'phone' => LIST_PHONE]], [], 'namesake'],
    'two and one has the phone' => [[['name' => LIST_FULL, 'phone' => LIST_PHONE], ['name' => LIST_FULL]], [], 'link:phone:1'],
    'the second phone of the row' => [[['name' => LIST_FULL, 'phone' => LIST_PHONE], ['name' => LIST_FULL]], ['phoneText' => LIST_OTHER_PHONE.' / '.LIST_PHONE], 'link:phone:1'],
    'only outside the registry' => [[['name' => LIST_FULL, 'phone' => LIST_PHONE, 'outside' => true]], [], 'needs_check'],
    'the phone in the second cell' => [[['name' => LIST_FULL, 'phone' => LIST_PHONE], ['name' => LIST_FULL]], ['phoneText' => LIST_OTHER_PHONE, 'phoneSecondaryText' => LIST_PHONE], 'link:phone:1'],
    'a cut name that somebody has' => [[['name' => LIST_FULL]], ['nameCut' => true], 'name_cut'],
    'two words' => [[['name' => 'نادر الطويل', 'phone' => LIST_PHONE]], ['name' => 'نادر الطويل'], 'possible_same'],
]);
