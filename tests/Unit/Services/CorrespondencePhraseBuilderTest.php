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

it('prints the amount in bold figures, without the words', function () {
    $individual = (string) correspondencePhrases()->individualRequest(correspondenceLine(Gender::Male), 'سبب تجريبي');
    $group = (string) correspondencePhrases()->groupRequest(2, null, '900.50', Currency::Usd);

    expect($individual)->toContain('مالية بقيمة <strong><span dir="ltr">300</span> شيكل</strong> للأخ/')
        ->not->toContain('(')
        ->and($group)->toContain('<strong><span dir="ltr">900.50</span> دولار</strong>');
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
