<?php

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\Gender;
use App\Services\Pdf\CorrespondenceData;
use App\Services\Pdf\CorrespondenceLine;
use App\Services\SettingsService;
use App\Services\Word\CorrespondenceWordRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function wordLetter(CorrespondenceKind $kind, string $reason = 'سبب تجريبي', string $name = 'اسم تجريبي'): CorrespondenceData
{
    $line = new CorrespondenceLine($name, '100000001', '059000001', Gender::Male, 'مهمة تجريبية', '100.50', Currency::Ils, null, 'لجنة تجريبية'); // @fake-pii

    return new CorrespondenceData(
        kind: $kind,
        outgoingNumber: '15/2030',
        issuedAt: CarbonImmutable::parse('2030-03-04', 'UTC'),
        recipientName: 'مستلم تجريبي',
        recipientTitle: 'منصب المستلم التجريبي',
        signatoryName: 'موقع تجريبي',
        signatoryTitle: 'صفة الموقع',
        currency: Currency::Ils,
        totalAmount: '201.00',
        governorateName: null,
        reason: $reason,
        lines: $kind === CorrespondenceKind::Group ? [$line, $line] : [$line],
        originSenders: ['لجنة تجريبية'],
    );
}

/** @return array<string, string> the parts of the Word file by name */
function wordParts(CorrespondenceData $data): array
{
    $path = tempnam(sys_get_temp_dir(), 'word-test');
    file_put_contents($path, app(CorrespondenceWordRenderer::class)->render($data));
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();
    $parts = [];

    for ($index = 0; $index < $zip->numFiles; $index++) {
        $parts[(string) $zip->getNameIndex($index)] = (string) $zip->getFromIndex($index);
    }

    $zip->close();
    unlink($path);

    return $parts;
}

function wordXml(string $part): DOMDocument
{
    $xml = new DOMDocument;
    expect($xml->loadXML($part))->toBeTrue();

    return $xml;
}

/** @return list<string> the text of every paragraph that has one */
function wordTexts(string $document): array
{
    $texts = [];

    foreach (wordXml($document)->getElementsByTagName('p') as $paragraph) {
        $texts[] = trim($paragraph->textContent);
    }

    return array_values(array_filter($texts, fn (string $text): bool => $text !== ''));
}

it('packs well-formed parts that name each other', function (CorrespondenceKind $kind) {
    $parts = wordParts(wordLetter($kind));

    expect(array_keys($parts))->toBe(['[Content_Types].xml', '_rels/.rels', 'word/document.xml', 'word/styles.xml', 'word/_rels/document.xml.rels']);
    array_map(wordXml(...), $parts);
})->with([CorrespondenceKind::Individual, CorrespondenceKind::Group]);

it('writes the individual letter in the order of the form of the office', function () {
    expect(wordTexts(wordParts(wordLetter(CorrespondenceKind::Individual))['word/document.xml']))->toBe([
        'اليوم : الاثنين',
        'التاريخ : 2030-03-04',
        'الأخ المناضل / مستلم تجريبي',
        'حفظه الله',
        'منصب المستلم التجريبي',
        'تحية الوطن وبعد ،،،،',
        'الموضوع/ مساعدة مالية',
        'نأمل منكم الموافقة على صرف مساعدة مالية بقيمة 100.50 شيكل',
        'للأخ / اسم تجريبي صاحب هوية رقم / 100000001 ، رقم الجوال / 059000001 ، ( لجنة تجريبية ) حيث أن الأخ المذكور بحاجة إلى مساعدة مالية حيث أنه يمر بسبب تجريبي.', // @fake-pii
        'وتفضلوا بقبول فائق الاحترام .',
        'موقع تجريبي',
        'صفة الموقع',
    ]);
});

it('writes the table of a group letter from right to left with a repeated heading', function () {
    $document = wordParts(wordLetter(CorrespondenceKind::Group))['word/document.xml'];
    $texts = wordTexts($document);

    expect($texts)->toContain('الصفة')->toContain('مهمة تجريبية')->toContain('الإجمالي')->toContain('201 شيكل')
        ->and(implode("\n", $texts))->toContain('الواردة أسماؤهم من لجنة تجريبية في الكشف المرفق')
        ->and(substr_count($document, '<w:tblHeader/>'))->toBe(1)
        ->and(substr_count($document, '<w:bidiVisual/>'))->toBe(2);
});

it('leaves three dotted lines when the letter has no reason', function () {
    $document = wordParts(wordLetter(CorrespondenceKind::Individual, reason: ''))['word/document.xml'];

    expect(substr_count($document, '<w:bottom w:val="dotted"'))->toBe(3)
        ->and(implode("\n", wordTexts($document)))->toContain('حيث أنه يمر بالوضع التالي:');
});

it('keeps a text with markup or control characters readable', function () {
    $document = wordParts(wordLetter(CorrespondenceKind::Individual, "أ & ب <b>\u{1}", 'اسم "تجريبي" <i>'))['word/document.xml'];

    expect(implode("\n", wordTexts($document)))->toContain('بأ & ب <b>.')->toContain('للأخ / اسم "تجريبي" <i> صاحب');
});

it('carries the uploaded letterhead, else leaves its space', function () {
    $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    expect(wordParts(wordLetter(CorrespondenceKind::Individual))['word/document.xml'])->toContain('w:lineRule="exact"')->not->toContain('rIdPicture');

    app(SettingsService::class)->setHeaderImage('data:image/png;base64,'.$png, null);
    $parts = wordParts(wordLetter(CorrespondenceKind::Individual));

    expect($parts['word/media/letterhead.png'])->toBe(base64_decode($png))
        ->and($parts['word/document.xml'])->toContain('r:embed="rIdPicture"')
        ->and($parts['word/_rels/document.xml.rels'])->toContain('media/letterhead.png');
});
