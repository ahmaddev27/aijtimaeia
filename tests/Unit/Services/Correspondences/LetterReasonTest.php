<?php

use App\Services\Correspondences\LetterReason;
use App\Services\Pdf\CorrespondencePhraseBuilder;

it('turns a case description into the reason of the letter', function (?string $description, string $expected) {
    expect(LetterReason::from($description))->toBe($expected);
})->with([
    'keeps what follows «يعاني من»' => ['يعاني من مرض مزمن.', 'مرض مزمن'],
    'feminine form' => ['تعاني من إعاقة حركية', 'إعاقة حركية'],
    'after «حيث»' => ['حيث يعاني من فقدان المعيل', 'فقدان المعيل'],
    'after «حيث أن»' => ['حيث أن المذكور يعاني من ضيق الحال،', 'ضيق الحال'],
    'after «الأخ المذكور»' => ['الأخ المذكور يعاني من ظروف صعبة؛', 'ظروف صعبة'],
    'after «الأخت المذكورة أعلاه»' => ['الأخت المذكورة أعلاه تعاني من مرض', 'مرض'],
    'after «حيث أنه»' => ['حيث أنه يعاني من البطالة', 'البطالة'],
    'first person, as on the public form' => ['أعاني من مرض في القلب', 'مرض في القلب'],
    'first person plural' => ['نعاني من انقطاع الدخل', 'انقطاع الدخل'],
    'after «يمر بـ»' => ['يمر بظروف صعبة', 'ظروف صعبة'],
    'after «حيث أنها تمر بـ»' => ['حيث أنها تمر بـ ظروف صعبة', 'ظروف صعبة'],
    'collapses lines and spaces' => ["يعاني   من\nمرض\r\n  مزمن  ", 'مرض مزمن'],
    'drops several closing marks' => ['يعاني من مرض ... ،؛:', 'مرض'],
    'introduces any other text' => ['أسرة من ستة أفراد بلا دخل.', 'الوضع التالي: أسرة من ستة أفراد بلا دخل'],
    'does not cut a longer word' => ['المعاني من حولنا صعبة', 'الوضع التالي: المعاني من حولنا صعبة'],
    'only the opening words' => ['يعاني من', 'الوضع التالي: يعاني من'],
    'empty' => ['', CorrespondencePhraseBuilder::DEFAULT_REASON],
    'blank' => ["  \n ", CorrespondencePhraseBuilder::DEFAULT_REASON],
    'null' => [null, CorrespondencePhraseBuilder::DEFAULT_REASON],
    'only punctuation' => ['...', CorrespondencePhraseBuilder::DEFAULT_REASON],
]);

it('drops the introduction an old letter holds before «يمر بـ»', function (?string $stored, ?string $printed) {
    expect(LetterReason::stored($stored))->toBe($printed);
})->with([
    'an old reason' => ['الوضع التالي: يمر بظروف صعبة', 'ظروف صعبة'],
    'an introduced description' => ['الوضع التالي: أسرة بلا دخل', 'الوضع التالي: أسرة بلا دخل'],
    'a plain reason' => ['مرض مزمن', 'مرض مزمن'],
    'nothing' => [null, null],
]);

it('keeps a description of 5000 characters whole', function () {
    $text = str_repeat('أ', 5000);

    expect(mb_strlen(LetterReason::from('يعاني من '.$text)))->toBe(5000);
});

it('keeps a typed text as it is, without an introduction', function (?string $typed, string $stored) {
    expect(LetterReason::typed($typed))->toBe($stored);
})->with([
    'plain words' => ["ظروف صحية\n  صعبة.", 'ظروف صحية صعبة'],
    'its own introduction' => ['الوضع التالي: مرض مزمن', 'الوضع التالي: مرض مزمن'],
    'starts with يعاني من' => ['يعاني من مرض مزمن،', 'مرض مزمن'],
    'starts with تعاني من' => ['تعاني من ظروف صعبة', 'ظروف صعبة'],
    'starts with يمر بـ' => ['يمر بظروف صعبة', 'ظروف صعبة'],
    'starts with تمر بـ' => ['تمر بـ ظروف صعبة', 'ظروف صعبة'],
    'nothing' => [null, ''],
    'blank' => ["  \n ", ''],
    'only the introduction' => ['الوضع التالي:', ''],
    'only يعاني من' => ['يعاني من', ''],
    'only تعاني من' => ['تعاني من ', ''],
    'both introductions' => ['يعاني من الوضع التالي:', ''],
    'a word that only starts like it' => ['يعاني منذ سنة', 'يعاني منذ سنة'],
]);
