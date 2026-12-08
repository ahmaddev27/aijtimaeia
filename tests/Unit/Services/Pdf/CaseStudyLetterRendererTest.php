<?php

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Services\Pdf\LetterData;
use App\Services\Pdf\PreviousLetterRow;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

function letterData(array $previous = [], Gender $gender = Gender::Male): LetterData
{
    return new LetterData(
        outgoingNumber: '15/2026',
        issuedAt: CarbonImmutable::parse('2026-03-04 08:00:00', 'UTC'),
        signatoryName: 'فلان الموقع',
        personName: 'فلان الفلاني',
        nationalId: '900000000',
        gender: $gender,
        maritalStatus: MaritalStatus::Married,
        familySize: 7,
        housingLabel: 'بيت إيجار',
        housingCondition: 'متهالك',
        rentWithCurrency: '300 دولار',
        description: "الفقرة الأولى.\n\nالفقرة الثانية.",
        task: 'تقديم المساعدة الممكنة',
        previousLetters: $previous,
        birthDate: '01-02-1980',
        governorate: 'الشمال',
        sector: 'قطاع ص',
    );
}

function previousRow(): PreviousLetterRow
{
    return new PreviousLetterRow('فلان الفلاني', '900000000', '150 شيكل', CarbonImmutable::parse('2026-01-10 08:00:00', 'UTC'), 'مصروفة');
}

function renderer(): CaseStudyLetterRenderer
{
    return app(CaseStudyLetterRenderer::class);
}

/**
 * The x position of every text run in the PDF, grouped by baseline, top line first.
 *
 * @return list<list<float>>
 */
function pdfTextLines(string $pdf): array
{
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams);
    $lines = [];
    foreach ($streams[1] as $stream) {
        $content = @gzuncompress($stream);
        if ($content === false) {
            continue;
        }
        preg_match_all('/BT ([\d.]+) ([\d.]+) Td/', $content, $runs, PREG_SET_ORDER);
        foreach ($runs as [, $x, $y]) {
            $lines[sprintf('%.1f', $y)][] = (float) $x;
        }
    }

    return array_values($lines);
}

it('writes the fixed order and sentences of the letter', function () {
    $html = renderer()->html(letterData());

    expect($html)->toContain('الموضوع : دراسة حالة لــ فلان الفلاني')
        ->toMatch('/>التاريخ<\/td>\s*<td class="colon" nowrap>:<\/td>\s*<td class="value" nowrap><span dir="ltr">04-03-2026<\/span>/u')
        ->toMatch('/>رقم الصادر<\/td>\s*<td class="colon" nowrap>:<\/td>\s*<td class="value" nowrap><span dir="ltr">15\/2026<\/span>/u')
        ->toContain('وأسرته مكونة من سبعة أفراد')
        ->toContain('ويدفع إيجاراً شهرياً قدره <span dir="ltr">300</span> دولار')
        ->toContain('وحالة المسكن متهالك')
        ->toContain('المهمة : تقديم المساعدة الممكنة')
        ->toContain('وتفضلوا بقبول فائق الاحترام')
        ->toContain('أمين سر اللجنة الاجتماعية');
    expect(mb_strpos($html, 'التاريخ'))->toBeLessThan(mb_strpos($html, 'رقم الصادر'))
        ->and(mb_strpos($html, 'رقم الصادر'))->toBeLessThan(mb_strpos($html, 'الموضوع'))
        ->and(mb_strpos($html, 'الموضوع'))->toBeLessThan(mb_strpos($html, 'المهمة'))
        ->and(mb_strpos($html, 'المهمة'))->toBeLessThan(mb_strpos($html, 'وتفضلوا'));
});

it('prints the date and the outgoing number flush on the left margin, one line each', function (string $outgoing, int $fontSize) {
    config(['letter.font_size_pt' => $fontSize]);
    $data = new LetterData(...[...get_object_vars(letterData()), 'outgoingNumber' => $outgoing]);

    [$dateLine, $outgoingLine] = array_slice(pdfTextLines(renderer()->render($data)), 0, 2);

    // The left margin is 20 mm. A wrapped or squeezed cell leaves fewer runs on the line, or crowds them at the margin.
    $leftMargin = 20 * 72 / 25.4;
    foreach ([$dateLine, $outgoingLine] as $runs) {
        expect(count($runs))->toBeGreaterThanOrEqual(3)
            ->and(min($runs))->toEqualWithDelta($leftMargin, 0.5)
            ->and(max($runs) - min($runs))->toBeGreaterThan(2 * $fontSize)
            ->and(max($runs))->toBeLessThan(595.28 / 2);
    }
})->with([
    'short number' => ['1/2026', 14],
    'long number' => ['123456/2026', 14],
    'large font' => ['15/2026', 20],
    'small font' => ['99999/2026', 12],
]);

it('does not print the greeting, the intro or the day name in the header', function () {
    $html = renderer()->html(letterData());

    expect($html)->not->toContain('حفظه الله')->not->toContain('تحية الوطن وبعد')->not->toContain('بالإشارة إلى كتابكم')
        ->not->toContain('الأخ المناضل')
        ->not->toContain('اليوم:')->not->toContain('المذكور صاحب الحالة التالية');
});

it('escapes the person name in the subject line', function () {
    $data = letterData();
    $data = new LetterData(...[...get_object_vars($data), 'personName' => '<b>x</b>']);

    expect(renderer()->html($data))->toContain('الموضوع : دراسة حالة لــ &lt;b&gt;x&lt;/b&gt;');
});

it('uses bullets and no numbering for the points', function () {
    $html = renderer()->html(letterData());

    expect($html)->toContain('<ul class="points">')
        ->and(substr_count($html, '<li>'))->toBe(4)
        ->and($html)->not->toMatch('/(^|>|\s)[1-4]\.\s/u');
});

it('keeps dates, ids and amounts in LTR isolates', function () {
    $html = renderer()->html(letterData([previousRow()]));

    expect($html)->toContain('من مواليد عام <span dir="ltr">01-02-1980</span>')
        ->toContain('رقم هوية <span dir="ltr">900000000</span>')
        ->toContain('<td><span dir="ltr">900000000</span></td>')
        ->toContain('<td><span dir="ltr">150</span> شيكل</td>')
        ->toContain('<td><span dir="ltr">10-01-2026</span></td>');
});

it('aligns the signature block to the end side, not the centre', function () {
    $html = renderer()->html(letterData());

    expect($html)->toContain('.signature { margin-top: 40px; text-align: left; }')
        ->toContain('<div class="signature">');
    preg_match('/<div class="signature">(.*?)<\/div>\s*<\/div>/su', $html, $block);
    expect($block[1])->toContain('فلان الموقع')->toContain('أمين سر اللجنة الاجتماعية');
});

it('keeps the description paragraphs and uses the feminine forms for a woman', function () {
    $html = renderer()->html(letterData(gender: Gender::Female));

    expect($html)->toContain('الفقرة الأولى.')->toContain('الفقرة الثانية.')
        ->toContain('الأخت المذكورة')->toContain('صاحبة رقم هوية')->toContain('وتدفع إيجاراً');
});

it('prints the empty bordered box for a first letter and the table for a second', function () {
    $first = renderer()->html(letterData());

    expect($first)->toContain('<table class="previous">')
        ->toContain('<td colspan="6" class="no-previous">لم يسجل طرفنا أي مساعدة اجتماعية</td>')
        ->not->toContain('حالة الكتاب')->not->toContain('يخرج بشكل تلقائي');

    $second = renderer()->html(letterData([previousRow()]));

    expect($first)->not->toContain('المساعدات الاجتماعية السابقة المسجلة طرفنا');
    expect($second)->toContain('<th colspan="6" class="previous-title">المساعدات الاجتماعية السابقة المسجلة طرفنا</th>')
        ->and(mb_strpos($second, 'المساعدات الاجتماعية السابقة'))->toBeLessThan(mb_strpos($second, 'حالة الكتاب'))
        ->and($second)->not->toContain('لم يسجل طرفنا')
        ->toContain('حالة الكتاب')->toContain('رقم الهوية')->toContain('background-color: #92D050')->not->toContain('#4CAF50')->toContain('150')->toContain('شيكل')->toContain('10-01-2026')->toContain('مصروفة');
});

it('has no rent sentence for a non-tenant', function () {
    $data = letterData();
    $owner = new LetterData(...[...get_object_vars($data), 'rentWithCurrency' => null]);

    expect(renderer()->html($owner))->not->toContain('إيجاراً شهرياً');
});

it('renders an application/pdf binary quickly without writing to storage', function () {
    $before = StorageSnapshot::files();
    $started = microtime(true);

    $pdf = renderer()->render(letterData([previousRow()]));

    expect(substr($pdf, 0, 5))->toBe('%PDF-')
        ->and(microtime(true) - $started)->toBeLessThan(2.0)
        ->and(StorageSnapshot::files())->toBe($before);
});

/** The page size mPDF wrote into the PDF, as rounded points. */
function pageWidth(string $pdf): int
{
    preg_match('/\/MediaBox \[0 0 ([\d.]+) ([\d.]+)\]/', $pdf, $match);

    return (int) round((float) $match[1]);
}

it('takes the paper size from the settings, so changing it changes the next PDF', function () {
    $settings = app(SettingsService::class);

    $a4 = pageWidth(renderer()->render(letterData()));
    $settings->update([SettingsService::PAPER_SIZE => 'A5'], null);
    $a5 = pageWidth(renderer()->render(letterData()));

    expect($a4)->toBe(595)->and($a5)->toBe(420);
});

it('falls back to the configured paper when the settings have no row', function () {
    config(['letter.paper' => 'A5']);

    expect(pageWidth(renderer()->render(letterData())))->toBe(420);
});

it('prints the header image only in image mode', function () {
    $settings = app(SettingsService::class);
    $png = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    $settings->setHeaderImage($png, null);

    expect(renderer()->html(letterData()))->not->toContain('data:image/png');

    $settings->update([SettingsService::HEADER_MODE => 'image'], null);

    expect(renderer()->html(letterData()))->toContain($png)
        ->and(substr(renderer()->render(letterData()), 0, 5))->toBe('%PDF-');
});

it('uses the configured font when the file exists and falls back otherwise', function () {
    $bundled = config('letter.bundled_font_path');
    $copy = tempnam(sys_get_temp_dir(), 'ttf');
    copy($bundled, $copy);

    config(['letter.font_path' => $copy]);
    expect(renderer()->fontPath())->toBe($copy);

    config(['letter.font_path' => '/missing/font.ttf']);
    expect(renderer()->fontPath())->toBe($bundled);

    unlink($copy);
});

it('prints the sender line directly above the subject, escaped', function () {
    $data = new LetterData(...[...get_object_vars(letterData()), 'senderName' => 'جهة <i>تجريبية</i>']);
    $html = renderer()->html($data);

    expect($html)->toMatch('/<div class="subject">من : جهة &lt;i&gt;تجريبية&lt;\/i&gt;<\/div>\s*<div class="subject">الموضوع/u');
});

it('omits the sender line when the study has no sender', function () {
    $html = renderer()->html(letterData());

    expect($html)->not->toContain('<div class="subject">من :')
        ->and($html)->toContain('الموضوع : دراسة حالة');
});
