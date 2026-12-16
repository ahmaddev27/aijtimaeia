<?php

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\Gender;
use App\Services\Pdf\CorrespondenceData;
use App\Services\Pdf\CorrespondenceLine;
use App\Services\Pdf\CorrespondenceRenderer;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PdfTextLines;

uses(RefreshDatabase::class);

/** @param  list<array{name: string, title: string}>  $signatories */
function correspondenceData(CorrespondenceKind $kind, array $signatories, int $lines = 1): CorrespondenceData
{
    $rows = array_map(
        fn (int $n): CorrespondenceLine => new CorrespondenceLine("اسم تجريبي {$n}", "10000000{$n}", "05900000{$n}", Gender::Male, 'مهمة تجريبية', '100.50', Currency::Ils), // @fake-pii
        range(1, $lines),
    );

    return new CorrespondenceData(
        kind: $kind,
        outgoingNumber: '15/2030',
        issuedAt: CarbonImmutable::parse('2030-03-04', 'UTC'),
        recipientName: 'مستلم تجريبي',
        recipientTitle: 'منصب المستلم التجريبي',
        signatories: $signatories,
        currency: Currency::Ils,
        totalAmount: '201.00',
        governorateName: 'محافظة تجريبية',
        reason: 'سبب تجريبي',
        lines: $rows,
    );
}

function oneSignatory(): array
{
    return [['name' => 'موقع أول', 'title' => 'أمين سر لجنة الشؤون الاجتماعية']];
}

it('prints the individual wording in order', function () {
    $html = app(CorrespondenceRenderer::class)->html(correspondenceData(CorrespondenceKind::Individual, oneSignatory()));

    expect($html)->toContain('الأخ المناضل /')
        ->toContain('مستلم تجريبي حفظه الله')
        ->toContain('منصب المستلم التجريبي')
        ->toContain('تحية الوطن وبعد،،')
        ->toContain('الموضوع: مساعدة عاجلة.')
        ->toContain('سبب تجريبي')
        ->toContain('وتفضلوا بقبول فائق الاحترام')
        ->not->toContain('<thead>')
        ->and(mb_strpos($html, 'تحية الوطن'))->toBeLessThan(mb_strpos($html, 'الموضوع'))
        ->and(mb_strpos($html, 'الموضوع'))->toBeLessThan(mb_strpos($html, 'وتفضلوا'));
});

it('prints the group table with a repeating header and the total row', function () {
    $html = app(CorrespondenceRenderer::class)->html(correspondenceData(CorrespondenceKind::Group, oneSignatory(), 2));

    expect($html)->toContain('الموضوع: مساعدات مالية')
        ->toContain('<thead>')
        ->toContain('<th>م</th><th>الاسم</th><th>رقم الهوية</th><th>رقم الجوال</th><th>المبلغ</th>')
        ->toContain('اسم تجريبي 1')
        ->toContain('اسم تجريبي 2')
        ->toContain('الإجمالي')
        ->toContain('من محافظة محافظة تجريبية')
        ->toContain('100.50')
        ->toContain('201');
});

it('prints the uploaded letterhead in both kinds, with nothing else to choose in the settings', function (CorrespondenceKind $kind) {
    $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    app(SettingsService::class)->setHeaderImage($png, null);

    expect(app(CorrespondenceRenderer::class)->html(correspondenceData($kind, oneSignatory(), 2)))->toContain($png);
})->with([CorrespondenceKind::Individual, CorrespondenceKind::Group]);

it('centres the subject line like the case study letter', function (CorrespondenceKind $kind) {
    $html = app(CorrespondenceRenderer::class)->html(correspondenceData($kind, oneSignatory()));

    expect($html)->toMatch('/\.subject \{[^}]*text-align: center;[^}]*\}/');
})->with([CorrespondenceKind::Individual, CorrespondenceKind::Group]);

it('prints one signature, with the secretary title, aligned to the end when there is no second signatory', function () {
    $html = app(CorrespondenceRenderer::class)->html(correspondenceData(CorrespondenceKind::Individual, oneSignatory()));

    expect($html)->toContain('موقع أول')
        ->toContain('أمين سر لجنة الشؤون الاجتماعية')
        ->toContain('<table class="signature" align="left">')
        ->not->toContain('<table class="signatures">')
        ->not->toContain('موقع ثان');
});

it('starts the title of the recipient under the first letter of the name', function () {
    // The title repeats the words of the name line, so both lines have one width and must start at one position.
    $data = new CorrespondenceData(...[
        ...get_object_vars(correspondenceData(CorrespondenceKind::Individual, oneSignatory())),
        'recipientTitle' => 'مستلم تجريبي حفظه الله',
    ]);

    [$nameLine, $titleLine] = array_slice(PdfTextLines::of(app(CorrespondenceRenderer::class)->render($data)), 3, 2);

    expect($nameLine)->toHaveCount(2)
        ->and($titleLine)->toHaveCount(1)
        ->and($titleLine[0])->toEqualWithDelta(min($nameLine), 0.5);
});

it('prints no empty line when the recipient has no title', function () {
    $data = new CorrespondenceData(...[
        ...get_object_vars(correspondenceData(CorrespondenceKind::Individual, oneSignatory())),
        'recipientTitle' => ' ',
    ]);

    expect(substr_count(app(CorrespondenceRenderer::class)->html($data), '<td class="salutation"'))->toBe(1);
});

it('prints two signatures side by side when there is a second signatory', function () {
    $signatories = [...oneSignatory(), ['name' => 'موقع ثان', 'title' => 'صفة الموقع الثاني']];
    $html = app(CorrespondenceRenderer::class)->html(correspondenceData(CorrespondenceKind::Individual, $signatories));

    expect($html)->toContain('موقع أول')->toContain('موقع ثان')->toContain('صفة الموقع الثاني')->toContain('<table class="signatures">');
});

it('still renders the closing and the signature when the reason is as long as a case description may be', function () {
    $long = trim(str_repeat('ظروف اقتصادية صعبة جدا ومستمرة منذ مدة طويلة ', 110));
    $data = correspondenceData(CorrespondenceKind::Individual, oneSignatory());
    $data = new CorrespondenceData(...[...get_object_vars($data), 'reason' => mb_substr($long, 0, 5000)]);
    $renderer = app(CorrespondenceRenderer::class);

    $pdf = $renderer->render($data);

    expect($pdf)->toStartWith('%PDF')
        ->and($renderer->html($data))->toContain('وتفضلوا بقبول فائق الاحترام')->toContain('موقع أول')
        ->and(PdfTextLines::of($pdf))->not->toBeEmpty();
});
