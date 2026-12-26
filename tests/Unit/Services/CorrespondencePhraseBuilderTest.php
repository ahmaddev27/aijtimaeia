<?php

use App\Enums\Currency;
use App\Enums\Gender;
use App\Services\Pdf\CorrespondenceLine;
use App\Services\Pdf\CorrespondencePhraseBuilder;
use App\Services\Pdf\LetterPhraseBuilder;

function correspondencePhrases(): CorrespondencePhraseBuilder
{
    return new CorrespondencePhraseBuilder(new LetterPhraseBuilder);
}

function correspondenceLine(?Gender $gender, string $amount = '300.00', Currency $currency = Currency::Ils, string $task = ''): CorrespondenceLine
{
    return new CorrespondenceLine('اسم تجريبي', '000000000', '0000000000', $gender, $task, $amount, $currency); // @fake-pii
}

it('picks the gendered words of the request', function (Gender $gender, array $expected) {
    $phrases = correspondencePhrases();

    expect([
        $phrases->toBrother($gender),
        $phrases->suffers($gender),
        $phrases->applied($gender),
        $phrases->toBeAbleTo($gender),
    ])->toBe($expected);
})->with([
    'male' => [Gender::Male, ['للأخ', 'يعاني', 'تقدم', 'ليتمكن']],
    'female' => [Gender::Female, ['للأخت', 'تعاني', 'تقدمت', 'لتتمكن']],
]);

it('writes the addressee line', function () {
    expect(correspondencePhrases()->addresseeSalutation())->toBe('الأخ المناضل /')
        ->and(correspondencePhrases()->addresseeName('اسم المستلم'))->toBe('اسم المستلم حفظه الله');
});

it('writes the amount in words with the currency word', function (string $amount, Currency $currency, ?string $words) {
    expect(correspondencePhrases()->amountInWords($amount, $currency))->toBe($words);
})->with([
    ['0.50', Currency::Ils, 'خمسون من مئة شيكل'],
    ['1', Currency::Ils, 'شيكل واحد'],
    ['1', Currency::Usd, 'دولار واحد'],
    ['2', Currency::Ils, 'شيكلان'],
    ['2', Currency::Usd, 'دولاران'],
    ['3', Currency::Ils, 'ثلاثة شواكل'],
    ['3', Currency::Usd, 'ثلاثة دولارات'],
    ['10', Currency::Ils, 'عشرة شواكل'],
    ['11', Currency::Ils, 'أحد عشر شيكلاً'],
    ['11', Currency::Usd, 'أحد عشر دولاراً'],
    ['25', Currency::Ils, 'خمسة وعشرون شيكلاً'],
    ['100', Currency::Ils, 'مائة شيكل'],
    ['101', Currency::Ils, 'مائة شيكل وشيكل واحد'],
    ['102', Currency::Usd, 'مائة دولار ودولاران'],
    ['103', Currency::Ils, 'مائة وثلاثة شواكل'],
    ['200', Currency::Ils, 'مائتا شيكل'],
    ['1001.50', Currency::Ils, 'ألف شيكل وشيكل واحد وخمسون من مئة'],
    ['250', Currency::Ils, 'مائتان وخمسون شيكلاً'],
    ['1000', Currency::Usd, 'ألف دولار'],
    ['2000', Currency::Usd, 'ألفا دولار'],
    ['1250.00', Currency::Usd, 'ألف ومائتان وخمسون دولاراً'],
    ['11000', Currency::Usd, 'أحد عشر ألف دولار'],
    ['20000', Currency::Ils, 'عشرون ألف شيكل'],
    ['20500', Currency::Ils, 'عشرون ألفاً وخمسمائة شيكل'],
    ['200000', Currency::Ils, 'مائتا ألف شيكل'],
    ['101000', Currency::Ils, 'مائة ألف وألف شيكل'],
    ['102000', Currency::Usd, 'مائة ألف وألفا دولار'],
    ['1500.50', Currency::Ils, 'ألف وخمسمائة شيكل وخمسون من مئة'],
    ['300.50', Currency::Ils, 'ثلاثمائة شيكل وخمسون من مئة'],
    ['1000000000', Currency::Ils, null],
]);

it('prints the amount of the individual letter in bold figures and in words, and the total of a group in figures', function () {
    $individual = (string) correspondencePhrases()->individualRequest(correspondenceLine(Gender::Male), 'سبب تجريبي');
    $group = (string) correspondencePhrases()->groupRequest(2, null, '900.50', Currency::Usd);

    expect($individual)->toContain('مالية بقيمة <strong><span dir="ltr">300</span> شيكل</strong> (ثلاثمائة شيكل) للأخ/')
        ->and($group)->toContain('<strong><span dir="ltr">900.50</span> دولار</strong>')
        ->not->toContain('(');
});

it('leaves the words out when the amount is too large to write', function () {
    $text = (string) correspondencePhrases()->individualRequest(correspondenceLine(Gender::Male, '1000000000.00'), 'سبب تجريبي');

    expect($text)->toContain('شيكل</strong> للأخ/')->not->toContain('(');
});

it('builds the individual request with the gendered words, the reason and the task', function () {
    $male = (string) correspondencePhrases()->individualRequest(correspondenceLine(Gender::Male, task: 'مهمة تجريبية'), 'سبب تجريبي');
    $female = (string) correspondencePhrases()->individualRequest(correspondenceLine(Gender::Female), 'سبب تجريبي');

    expect($male)->toContain('للأخ/ <strong>اسم تجريبي</strong> مهمة تجريبية، حيث')
        ->and($male)->toContain('يعاني من سبب تجريبي')
        ->and($male)->toContain('ليتمكن')
        ->and($female)->toContain('للأخت/ <strong>اسم تجريبي</strong>، حيث')
        ->and($female)->toContain('تعاني من سبب تجريبي')
        ->and($female)->toContain('لتتمكن');
});

it('gives the words around the reason as they are printed', function (Gender $gender, string $before, string $after) {
    $phrases = correspondencePhrases();

    expect($phrases->situationIntro($gender))->toBe($before)
        ->and($phrases->situationOutro($gender))->toBe($after)
        ->and((string) $phrases->individualRequest(correspondenceLine($gender), 'سبب تجريبي'))->toEndWith("، {$before} سبب تجريبي {$after}");
})->with([
    'male' => [Gender::Male, 'حيث يعاني من', 'وتقدم بطلب مساعدة مالية ليتمكن من سد احتياجات أسرته المعيشية والحياتية.'],
    'female' => [Gender::Female, 'حيث تعاني من', 'وتقدمت بطلب مساعدة مالية لتتمكن من سد احتياجات أسرتها المعيشية والحياتية.'],
]);

it('stops the request at the colon when there is no reason, and gives its end apart', function () {
    $line = correspondenceLine(null);

    expect((string) correspondencePhrases()->individualRequest($line, ''))->toEndWith('، حيث يعاني من الوضع التالي:')
        ->and(correspondencePhrases()->closingOf($line))->toStartWith('وتقدم بطلب')->toEndWith('والحياتية.');
});

it('prints dots for a number that is missing', function () {
    expect((string) correspondencePhrases()->numberOrDots('0000000000'))->toBe('<span dir="ltr">0000000000</span>') // @fake-pii
        ->and((string) correspondencePhrases()->numberOrDots(''))->toMatch('/^\.{20,}$/');
});

it('escapes the reason and the name of the individual request', function () {
    $line = new CorrespondenceLine('<i>اسم</i>', '000000000', '0000000000', Gender::Male, '', '300.00', Currency::Ils); // @fake-pii
    $text = (string) correspondencePhrases()->individualRequest($line, '<b>x</b>');

    expect($text)->not->toContain('<b>')->not->toContain('<i>');
});

it('builds the group request with the count, the governorate and the total', function () {
    $text = (string) correspondencePhrases()->groupRequest(3, 'محافظة تجريبية', '900.00', Currency::Usd);

    expect($text)->toContain('من محافظة محافظة تجريبية')
        ->and($text)->toContain('الكشف المرفق');
});

it('leaves the governorate out of the group request when there is none', function () {
    expect((string) correspondencePhrases()->groupRequest(2, null, '10.00', Currency::Ils))->not->toContain('من محافظة');
});
