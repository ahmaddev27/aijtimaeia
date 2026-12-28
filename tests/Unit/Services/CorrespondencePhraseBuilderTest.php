<?php

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\Gender;
use App\Services\Pdf\CorrespondenceData;
use App\Services\Pdf\CorrespondenceLine;
use App\Services\Pdf\CorrespondencePhraseBuilder;
use App\Services\Pdf\LetterPhraseBuilder;
use Carbon\CarbonImmutable;

function correspondencePhrases(): CorrespondencePhraseBuilder
{
    return new CorrespondencePhraseBuilder(new LetterPhraseBuilder);
}

function correspondenceLine(?Gender $gender, string $amount = '300.00', Currency $currency = Currency::Ils, ?string $sender = null): CorrespondenceLine
{
    return new CorrespondenceLine('اسم تجريبي', '000000000', '0000000000', $gender, '', $amount, $currency, null, $sender); // @fake-pii
}

/**
 * The sentence of a group letter of two studies.
 *
 * @param  list<string>  $governorates
 * @param  list<string>  $senders
 */
function groupSentence(array $governorates = [], array $senders = []): string
{
    return (string) correspondencePhrases()->groupRequest(new CorrespondenceData(
        kind: CorrespondenceKind::Group,
        outgoingNumber: '1/2030',
        issuedAt: CarbonImmutable::parse('2030-03-04', 'UTC'),
        recipientName: '',
        recipientTitle: '',
        signatoryName: '',
        signatoryTitle: '',
        currency: Currency::Usd,
        totalAmount: '900.50',
        governorateName: null,
        reason: null,
        lines: [correspondenceLine(Gender::Male), correspondenceLine(Gender::Female)],
        originGovernorates: $governorates,
        originSenders: $senders,
    ));
}

it('writes the addressee line', function () {
    expect(correspondencePhrases()->addresseeSalutation())->toBe('الأخ المناضل /')
        ->and(correspondencePhrases()->addresseeName('اسم المستلم'))->toBe('اسم المستلم حفظه الله');
});

it('prints dots for a number that is missing', function () {
    expect((string) correspondencePhrases()->numberOrDots('0000000000'))->toBe('<span dir="ltr">0000000000</span>') // @fake-pii
        ->and((string) correspondencePhrases()->numberOrDots(''))->toMatch('/^\.{20,}$/');
});

it('asks for the amount in bold and underlined, with no words after it', function () {
    expect((string) correspondencePhrases()->amountRequest(correspondenceLine(Gender::Male)))
        ->toBe('نأمل منكم الموافقة على صرف مساعدة مالية بقيمة <u><strong><span dir="ltr">300</span> شيكل</strong></u>');
});

it('writes who the request is for, the sender between brackets and the situation', function (Gender $gender, string $start, string $end) {
    $text = (string) correspondencePhrases()->personRequest(correspondenceLine($gender, sender: 'لجنة تجريبية'), 'ظروف اقتصادية صعبة');

    expect($text)->toStartWith($start)->toContain(' ، ( لجنة تجريبية ) حيث أن ')->toEndWith($end)
        ->and(mb_strpos($text, 'هوية رقم'))->toBeLessThan(mb_strpos($text, 'رقم الجوال'));
})->with([
    'male' => [Gender::Male, 'للأخ / <strong>اسم تجريبي</strong> صاحب هوية رقم / ', 'الأخ المذكور بحاجة إلى مساعدة مالية حيث أنه يمر بظروف اقتصادية صعبة.'],
    'female' => [Gender::Female, 'للأخت / <strong>اسم تجريبي</strong> صاحبة هوية رقم / ', 'الأخت المذكورة بحاجة إلى مساعدة مالية حيث أنها تمر بظروف اقتصادية صعبة.'],
]);

it('leaves the brackets out when nobody sent the study, and stops at the colon without a reason', function () {
    expect((string) correspondencePhrases()->personRequest(correspondenceLine(null), ''))
        ->not->toContain('(')
        ->toEndWith('حيث أنه يمر بالوضع التالي:');
});

it('escapes the name, the sender and the reason', function () {
    $line = new CorrespondenceLine('<i>اسم</i>', '', '', Gender::Male, '', '300.00', Currency::Ils, null, '<i>جهة</i>');

    expect((string) correspondencePhrases()->personRequest($line, '<b>x</b>'))->not->toContain('<b>')->not->toContain('<i>')
        ->and(groupSentence(senders: ['<i>جهة</i>']))->not->toContain('<i>');
});

it('names who sent the studies right after the names of the group letter', function (array $governorates, array $senders, string $origin) {
    expect(groupSentence($governorates, $senders))->toContain("أخ/وأخت الواردة أسماؤهم{$origin} في الكشف المرفق");
})->with([
    'nobody' => [[], [], ''],
    'one governorate' => [['السهل'], [], ' من محافظة السهل'],
    'two governorates' => [['السهل', 'الجبل'], [], ' من محافظتي السهل والجبل'],
    'three governorates' => [['السهل', 'الجبل', 'الوادي'], [], ' من محافظات السهل والجبل والوادي'],
    'a committee' => [[], ['اللجنة التجريبية'], ' من اللجنة التجريبية'],
    'a governorate and a committee' => [['السهل'], ['اللجنة التجريبية'], ' من محافظة السهل واللجنة التجريبية'],
]);

it('prints the count and the total of a group in figures', function () {
    expect(groupSentence())->toContain('لعدد <span dir="ltr">2</span> ')
        ->toContain('<strong><span dir="ltr">900.50</span> دولار</strong>');
});
