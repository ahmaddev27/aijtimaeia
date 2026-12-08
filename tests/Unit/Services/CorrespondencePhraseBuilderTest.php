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
    expect(correspondencePhrases()->addressee('اسم المستلم'))->toBe('الأخ المناضل / اسم المستلم حفظه الله');
});

it('writes the amount in words with the currency word', function (string $amount, Currency $currency, ?string $words) {
    expect(correspondencePhrases()->amountInWords($amount, $currency))->toBe($words);
})->with([
    ['300.00', Currency::Ils, 'ثلاثمائة شيكل'],
    ['2000', Currency::Usd, 'ألفان دولار'],
    ['1250.00', Currency::Usd, 'ألف ومائتان وخمسون دولار'],
    ['300.50', Currency::Ils, 'ثلاثمائة شيكل وخمسون من مئة'],
    ['1000000000', Currency::Ils, null],
]);

it('keeps the figures in the amount and adds the words in brackets', function () {
    $text = (string) correspondencePhrases()->amountWithWords('300.00', Currency::Ils);

    expect($text)->toContain('(ثلاثمائة شيكل)')
        ->and($text)->toContain('300');
});

it('builds the individual request with the gendered words, the reason and the task', function () {
    $male = (string) correspondencePhrases()->individualRequest(correspondenceLine(Gender::Male, task: 'مهمة تجريبية'), 'سبب تجريبي');
    $female = (string) correspondencePhrases()->individualRequest(correspondenceLine(Gender::Female), 'سبب تجريبي');

    expect($male)->toContain('للأخ/ اسم تجريبي')
        ->and($male)->toContain('مهمة تجريبية')
        ->and($male)->toContain('يعاني من سبب تجريبي')
        ->and($male)->toContain('ليتمكن')
        ->and($female)->toContain('للأخت/ اسم تجريبي')
        ->and($female)->toContain('تعاني من سبب تجريبي')
        ->and($female)->toContain('لتتمكن');
});

it('escapes the reason of the individual request', function () {
    $text = (string) correspondencePhrases()->individualRequest(correspondenceLine(Gender::Male), '<b>x</b>');

    expect($text)->not->toContain('<b>');
});

it('builds the group request with the count, the governorate and the total', function () {
    $text = (string) correspondencePhrases()->groupRequest(3, 'محافظة تجريبية', '900.00', Currency::Usd);

    expect($text)->toContain('من محافظة محافظة تجريبية')
        ->and($text)->toContain('الكشف المرفق');
});

it('leaves the governorate out of the group request when there is none', function () {
    expect((string) correspondencePhrases()->groupRequest(2, null, '10.00', Currency::Ils))->not->toContain('من محافظة');
});
