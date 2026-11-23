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

it('writes the identity sentence for every gender and marital status', function (Gender $gender, MaritalStatus $status, string $expected) {
    $sentence = phrases()->identity('فلان الفلاني', '900000000', $gender, $status, 5);

    expect($sentence)->toBe($expected);
})->with([
    [Gender::Male, MaritalStatus::Married, 'الأخ فلان الفلاني، هوية رقم 900000000، متزوج، أسرته مكونة من خمسة أفراد.'],
    [Gender::Male, MaritalStatus::Single, 'الأخ فلان الفلاني، هوية رقم 900000000، أعزب، أسرته مكونة من خمسة أفراد.'],
    [Gender::Male, MaritalStatus::Widowed, 'الأخ فلان الفلاني، هوية رقم 900000000، أرمل، أسرته مكونة من خمسة أفراد.'],
    [Gender::Male, MaritalStatus::Divorced, 'الأخ فلان الفلاني، هوية رقم 900000000، مطلق، أسرته مكونة من خمسة أفراد.'],
    [Gender::Female, MaritalStatus::Married, 'الأخت فلان الفلاني، هوية رقم 900000000، متزوجة، أسرتها مكونة من خمسة أفراد.'],
    [Gender::Female, MaritalStatus::Single, 'الأخت فلان الفلاني، هوية رقم 900000000، آنسة، أسرتها مكونة من خمسة أفراد.'],
    [Gender::Female, MaritalStatus::Widowed, 'الأخت فلان الفلاني، هوية رقم 900000000، أرملة، أسرتها مكونة من خمسة أفراد.'],
    [Gender::Female, MaritalStatus::Divorced, 'الأخت فلان الفلاني، هوية رقم 900000000، مطلقة، أسرتها مكونة من خمسة أفراد.'],
]);

it('uses the family size in the genitive after «من»', function () {
    $sentence = phrases()->identity('س', '1', Gender::Male, MaritalStatus::Married, 2);

    expect($sentence)->toEndWith('مكونة من فردين.');
});

it('writes the housing sentence by gender, with or without a condition', function () {
    $m = phrases();

    expect($m->housing(Gender::Male, 'منزل ملك', null))->toBe('المذكور يسكن في منزل ملك.')
        ->and($m->housing(Gender::Female, 'منزل إيجار', 'متهالك'))->toBe('المذكورة تسكن في منزل إيجار (متهالك).')
        ->and($m->housing(Gender::Male, 'منزل ملك', '  '))->toBe('المذكور يسكن في منزل ملك.');
});

it('writes the rent sentence by gender with the currency', function () {
    $m = phrases();

    expect($m->rent(Gender::Male, '150.00 دولار'))->toBe('ويدفع إيجاراً شهرياً قدره 150.00 دولار.')
        ->and($m->rent(Gender::Female, '400.00 شيكل'))->toBe('وتدفع إيجاراً شهرياً قدره 400.00 شيكل.');
});

it('leads the description by gender', function () {
    expect(phrases()->descriptionLead(Gender::Male))->toBe('المذكور صاحب الحالة التالية:')
        ->and(phrases()->descriptionLead(Gender::Female))->toBe('المذكورة صاحبة الحالة التالية:');
});
