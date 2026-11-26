<?php

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Services\Pdf\LetterPhraseBuilder;

function phrases(): LetterPhraseBuilder
{
    return new LetterPhraseBuilder;
}

it('picks the gendered words', function () {
    $m = phrases();

    expect($m->brother(Gender::Male))->toBe('الأخ')
        ->and($m->brother(Gender::Female))->toBe('الأخت')
        ->and($m->mentioned(Gender::Male))->toBe('المذكور')
        ->and($m->mentioned(Gender::Female))->toBe('المذكورة')
        ->and($m->owner(Gender::Male))->toBe('صاحب')
        ->and($m->owner(Gender::Female))->toBe('صاحبة')
        ->and($m->family(Gender::Male))->toBe('أسرته')
        ->and($m->family(Gender::Female))->toBe('أسرتها');
});

it('writes the intro paragraph in both genders', function (Gender $gender, string $word) {
    expect((string) phrases()->intro($gender, 'فلان الفلاني'))
        ->toStartWith('بالإشارة إلى كتابكم المرسل طرفنا، نفيدكم علماً')
        ->toEndWith('بخصوص '.$word.' / فلان الفلاني');
})->with([[Gender::Male, 'الأخ'], [Gender::Female, 'الأخت']]);

it('writes the full identity bullet with the numbers in LTR isolates', function (Gender $gender, string $expected) {
    $sentence = (string) phrases()->identity('فلان الفلاني', $gender, 5, '01-02-1980', '900000000', 'الشمال', 'قطاع ص');

    expect($sentence)->toBe($expected);
})->with([
    [Gender::Male, 'الأخ المذكور من مواليد عام <span dir="ltr">01-02-1980</span> صاحب رقم هوية <span dir="ltr">900000000</span> من محافظة الشمال، قطاع ص، وأسرته مكونة من خمسة أفراد.'],
    [Gender::Female, 'الأخت المذكورة من مواليد عام <span dir="ltr">01-02-1980</span> صاحبة رقم هوية <span dir="ltr">900000000</span> من محافظة الشمال، قطاع ص، وأسرتها مكونة من خمسة أفراد.'],
]);

it('leaves out the identity parts that have no data', function () {
    expect((string) phrases()->identity('س', Gender::Male, 2))->toBe('الأخ المذكور، وأسرته مكونة من فردين.')
        ->and((string) phrases()->identity('س', Gender::Male, 2, null, '1'))
        ->toBe('الأخ المذكور صاحب رقم هوية <span dir="ltr">1</span>، وأسرته مكونة من فردين.');
});

it('uses the family size in the genitive after «من»', function () {
    expect((string) phrases()->identity('س', Gender::Male, 2))->toEndWith('مكونة من فردين.');
});

it('writes the marital status for every gender and status', function (Gender $gender, MaritalStatus $status, string $expected) {
    expect((string) phrases()->residence($gender, $status, 'منزل ملك', null, null))->toBe($expected);
})->with([
    [Gender::Male, MaritalStatus::Married, 'متزوج ويسكن في منزل ملك.'],
    [Gender::Male, MaritalStatus::Single, 'أعزب ويسكن في منزل ملك.'],
    [Gender::Male, MaritalStatus::Widowed, 'أرمل ويسكن في منزل ملك.'],
    [Gender::Male, MaritalStatus::Divorced, 'مطلق ويسكن في منزل ملك.'],
    [Gender::Female, MaritalStatus::Married, 'متزوجة وتسكن في منزل ملك.'],
    [Gender::Female, MaritalStatus::Single, 'آنسة وتسكن في منزل ملك.'],
    [Gender::Female, MaritalStatus::Widowed, 'أرملة وتسكن في منزل ملك.'],
    [Gender::Female, MaritalStatus::Divorced, 'مطلقة وتسكن في منزل ملك.'],
]);

it('adds the rent for a tenant and the condition when recorded', function () {
    $m = phrases();

    expect((string) $m->residence(Gender::Male, MaritalStatus::Married, 'منزل إيجار', '150 دولار', 'متهالك'))
        ->toBe('متزوج ويسكن في منزل إيجار ويدفع إيجاراً شهرياً قدره <span dir="ltr">150</span> دولار وحالة المسكن متهالك.')
        ->and((string) $m->residence(Gender::Female, MaritalStatus::Single, 'منزل إيجار', '400 شيكل', '  '))
        ->toBe('آنسة وتسكن في منزل إيجار وتدفع إيجاراً شهرياً قدره <span dir="ltr">400</span> شيكل.');
});

it('escapes the dynamic text it puts into the HTML', function () {
    expect((string) phrases()->intro(Gender::Male, '<b>x</b>'))->toContain('&lt;b&gt;')->not->toContain('<b>');
});

it('leads the description by gender', function () {
    expect(phrases()->descriptionLead(Gender::Male))->toBe('المذكور صاحب الحالة التالية:')
        ->and(phrases()->descriptionLead(Gender::Female))->toBe('المذكورة صاحبة الحالة التالية:');
});
