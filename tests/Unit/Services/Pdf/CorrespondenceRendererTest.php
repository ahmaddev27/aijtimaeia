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

function correspondenceData(CorrespondenceKind $kind, int $lines = 1): CorrespondenceData
{
    $rows = array_map(
        fn (int $n): CorrespondenceLine => new CorrespondenceLine("اسم تجريبي {$n}", "10000000{$n}", "05900000{$n}", Gender::Male, 'مهمة تجريبية', '100.50', Currency::Ils, null, 'لجنة تجريبية'), // @fake-pii
        range(1, $lines),
    );

    return new CorrespondenceData(
        kind: $kind,
        outgoingNumber: '15/2030',
        issuedAt: CarbonImmutable::parse('2030-03-04', 'UTC'),
        recipientName: 'مستلم تجريبي',
        recipientTitle: 'منصب المستلم التجريبي',
        signatoryName: 'موقع تجريبي',
        signatoryTitle: 'أمين سر لجنة الشؤون الاجتماعية',
        currency: Currency::Ils,
        totalAmount: '201.00',
        governorateName: 'محافظة تجريبية',
        reason: 'سبب تجريبي',
        lines: $rows,
        originGovernorates: ['السهل'],
    );
}

it('prints the lines of the individual letter in the order of the form of the office', function () {
    $html = app(CorrespondenceRenderer::class)->html(correspondenceData(CorrespondenceKind::Individual));
    $parts = [
        'اليوم : ', 'التاريخ : <span dir="ltr">2030-03-04</span>', 'الأخ المناضل / مستلم تجريبي', '>حفظه الله<', 'منصب المستلم التجريبي',
        'تحية الوطن وبعد ،،،،', 'الموضوع/ مساعدة مالية', 'نأمل منكم الموافقة', '<u><strong><span dir="ltr">100.50</span> شيكل</strong></u>',
        'للأخ / <strong>اسم تجريبي 1</strong>', '100000001', '059000001', '( لجنة تجريبية )', 'سبب تجريبي.', 'وتفضلوا بقبول فائق الاحترام .', 'موقع تجريبي', // @fake-pii
    ];
    $places = array_map(fn (string $part): int|false => mb_strpos($html, $part), $parts);
    $sorted = $places;
    sort($sorted);

    expect($places)->not->toContain(false)->toBe($sorted)
        ->and($html)->not->toContain('<thead>')->not->toContain('15/2030')->not->toContain('مهمة تجريبية')->not->toContain('<table class="blank">');
});

it('prints the group table with a repeating header and the total row', function () {
    $html = app(CorrespondenceRenderer::class)->html(correspondenceData(CorrespondenceKind::Group, 2));

    expect($html)->toContain('الموضوع: مساعدات مالية')
        ->toContain('<thead>')
        ->toContain('<th>م</th><th>الاسم</th><th>الصفة</th><th>رقم الهوية</th><th>رقم الجوال</th><th>المبلغ</th>')
        ->toContain('<td>مهمة تجريبية</td>')
        ->toContain('<td colspan="5">الإجمالي</td>')
        ->toContain('اسم تجريبي 1')
        ->toContain('اسم تجريبي 2')
        ->toContain('الإجمالي')
        ->toContain('الواردة أسماؤهم من محافظة السهل في الكشف المرفق')
        ->toContain('100.50')
        ->toContain('201');
});

it('counts the governorate column in the total row, and leaves the cell of a missing role empty', function () {
    $line = new CorrespondenceLine('اسم تجريبي', '', '', Gender::Male, '', '100.00', Currency::Ils, 'محافظة تجريبية');
    $html = app(CorrespondenceRenderer::class)->html(new CorrespondenceData(...[
        ...get_object_vars(correspondenceData(CorrespondenceKind::Group)),
        'lines' => [$line],
        'showGovernorate' => true,
    ]));

    expect($html)->toContain('<th>الصفة</th><th>المحافظة</th>')
        ->toContain('<td></td>')
        ->toContain('<td colspan="6">الإجمالي</td>');
});

it('leaves dotted lines and dots to be filled by pen when the reason and the numbers are missing', function () {
    $data = new CorrespondenceData(...[
        ...get_object_vars(correspondenceData(CorrespondenceKind::Individual)),
        'reason' => '',
        'lines' => [new CorrespondenceLine('اسم تجريبي', '', '', Gender::Female, '', '100.00', Currency::Ils)],
    ]);
    $renderer = app(CorrespondenceRenderer::class);
    $html = $renderer->html($data);

    expect($html)->toContain('حيث أنها تمر بالوضع التالي:</div>')
        ->and(substr_count($html, '<tr><td>&nbsp;</td></tr>'))->toBe(3)
        ->and($html)->toContain('هوية رقم / ......')
        ->toContain('رقم الجوال / ......')
        ->and($renderer->render($data))->toStartWith('%PDF');
});

it('prints the uploaded letterhead in both kinds, with nothing else to choose in the settings', function (CorrespondenceKind $kind) {
    $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    app(SettingsService::class)->setHeaderImage($png, null);

    expect(app(CorrespondenceRenderer::class)->html(correspondenceData($kind, 2)))->toContain($png);
})->with([CorrespondenceKind::Individual, CorrespondenceKind::Group]);

it('centres the greeting of a group letter and the subject line', function (CorrespondenceKind $kind) {
    $html = app(CorrespondenceRenderer::class)->html(correspondenceData($kind));

    expect($html)->toMatch('/\.greeting \{[^}]*text-align: center;[^}]*\}/')
        ->toMatch('/\.subject \{[^}]*text-align: center;[^}]*\}/');
})->with([CorrespondenceKind::Individual, CorrespondenceKind::Group]);

it('prints one signature with the secretary title, at the left margin', function () {
    $html = app(CorrespondenceRenderer::class)->html(correspondenceData(CorrespondenceKind::Individual));

    expect(substr_count($html, '<table class="signature" align="left">'))->toBe(1)
        ->and($html)->toContain('موقع تجريبي')
        ->toContain('أمين سر لجنة الشؤون الاجتماعية');
});

it('prints the headings, the name and the amount in real bold', function (CorrespondenceKind $kind, int $least) {
    // Every text run but the plain words of the request: without a bold style all of them come out plain.
    expect(PdfTextLines::boldRuns(app(CorrespondenceRenderer::class)->render(correspondenceData($kind))))->toBeGreaterThan($least);
})->with([[CorrespondenceKind::Individual, 7], [CorrespondenceKind::Group, 10]]);

it('starts the title of the recipient under the first letter of the name', function () {
    // The title repeats the words of the name line, so both lines have one width and must start at one position.
    $data = new CorrespondenceData(...[
        ...get_object_vars(correspondenceData(CorrespondenceKind::Group)),
        'recipientTitle' => 'مستلم تجريبي حفظه الله',
    ]);

    [$nameLine, $titleLine] = array_slice(PdfTextLines::of(app(CorrespondenceRenderer::class)->render($data)), 3, 2);

    expect($nameLine)->toHaveCount(2)
        ->and($titleLine)->toHaveCount(1)
        ->and($titleLine[0])->toEqualWithDelta(min($nameLine), 0.5);
});

it('prints no empty line when the recipient has no title', function () {
    $data = new CorrespondenceData(...[
        ...get_object_vars(correspondenceData(CorrespondenceKind::Group)),
        'recipientTitle' => ' ',
    ]);

    expect(substr_count(app(CorrespondenceRenderer::class)->html($data), '<td class="salutation"'))->toBe(1);
});

it('still renders the closing and the signature when the reason is as long as a case description may be', function () {
    $long = trim(str_repeat('ظروف اقتصادية صعبة جدا ومستمرة منذ مدة طويلة ', 110));
    $data = correspondenceData(CorrespondenceKind::Individual);
    $data = new CorrespondenceData(...[...get_object_vars($data), 'reason' => mb_substr($long, 0, 5000)]);
    $renderer = app(CorrespondenceRenderer::class);

    $pdf = $renderer->render($data);

    expect($pdf)->toStartWith('%PDF')
        ->and($renderer->html($data))->toContain('وتفضلوا بقبول فائق الاحترام')->toContain('موقع تجريبي')
        ->and(PdfTextLines::of($pdf))->not->toBeEmpty();
});
