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
        recipientName: 'فلان المستلم',
        recipientTitle: 'مسؤول الشؤون الاجتماعية',
        signatoryName: 'فلان الموقع',
        personName: 'فلان الفلاني',
        nationalId: '900000000',
        gender: $gender,
        maritalStatus: MaritalStatus::Married,
        familySize: 7,
        housingLabel: 'بيت إيجار',
        housingCondition: 'متهالك',
        rentWithCurrency: '300 USD',
        description: "الفقرة الأولى.\n\nالفقرة الثانية.",
        task: 'تقديم المساعدة الممكنة',
        previousLetters: $previous,
    );
}

function previousRow(): PreviousLetterRow
{
    return new PreviousLetterRow('فلان الفلاني', '900000000', '150 ILS', CarbonImmutable::parse('2026-01-10 08:00:00', 'UTC'), 'مصروفة');
}

function renderer(): CaseStudyLetterRenderer
{
    return app(CaseStudyLetterRenderer::class);
}

it('writes the fixed order and sentences of the letter', function () {
    $html = renderer()->html(letterData());

    expect($html)->toContain('الأخ المناضل / فلان المستلم حفظه الله')
        ->toContain('مسؤول الشؤون الاجتماعية')
        ->toContain('تحية الوطن وبعد')
        ->toContain('الموضوع: دراسة حالة')
        ->toContain('رقم الصادر: 15/2026')
        ->toContain('التاريخ: 04-03-2026')
        ->toContain('اليوم: الأربعاء')
        ->toContain('أسرته مكونة من سبعة أفراد')
        ->toContain('ويدفع إيجاراً شهرياً قدره 300 USD')
        ->toContain('المهمة: تقديم المساعدة الممكنة')
        ->toContain('وتفضلوا بقبول فائق الاحترام')
        ->toContain('أمين سر اللجنة الاجتماعية');
    expect(mb_strpos($html, 'الموضوع'))->toBeLessThan(mb_strpos($html, 'المهمة'))
        ->and(mb_strpos($html, 'المهمة'))->toBeLessThan(mb_strpos($html, 'وتفضلوا'));
});

it('keeps the description paragraphs and uses the feminine forms for a woman', function () {
    $html = renderer()->html(letterData(gender: Gender::Female));

    expect($html)->toContain('الفقرة الأولى.')->toContain('الفقرة الثانية.')
        ->toContain('الأخت فلان الفلاني')->toContain('وتدفع إيجاراً');
});

it('prints the no-assistance sentence for a first letter and the table for a second', function () {
    expect(renderer()->html(letterData()))->toContain('لم يسجل طرفنا أي مساعدة اجتماعية')->not->toContain('حالة الكتاب');

    $second = renderer()->html(letterData([previousRow()]));

    expect($second)->not->toContain('لم يسجل طرفنا')
        ->toContain('حالة الكتاب')->toContain('150 ILS')->toContain('10-01-2026')->toContain('مصروفة');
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
