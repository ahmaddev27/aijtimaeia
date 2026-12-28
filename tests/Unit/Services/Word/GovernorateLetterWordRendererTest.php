<?php

use App\Services\Pdf\GovernorateLetterDocument;
use App\Services\Pdf\GovernorateLetterRenderer;
use App\Services\Word\GovernorateLetterWordRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\WordFile;

uses(RefreshDatabase::class);

/** @param  list<string>  $totals */
function governorateDocument(array $totals, ?string $note = null): GovernorateLetterDocument
{
    $row = ['serial' => 1, 'name' => 'اسم تجريبي', 'nationalId' => '100000001', 'phone' => '059000001', 'region' => 'منطقة تجريبية', 'summary' => 'ملخص تجريبي', 'proposed' => $totals === [] ? null : '100 شيكل']; // @fake-pii

    return new GovernorateLetterDocument(
        letterNumber: '3/2030',
        letterDate: CarbonImmutable::parse('2030-03-04'),
        governorate: 'محافظة تجريبية',
        accountName: 'حساب تجريبي',
        note: $note,
        rows: [$row, [...$row, 'serial' => 2]],
        proposedTotals: $totals,
    );
}

function governorateWordBody(GovernorateLetterDocument $document): string
{
    $parts = WordFile::parts(app(GovernorateLetterWordRenderer::class)->render($document));
    array_map(WordFile::xml(...), array_filter($parts, fn (string $name): bool => str_ends_with($name, '.xml') || str_ends_with($name, '.rels'), ARRAY_FILTER_USE_KEY));

    return $parts['word/document.xml'];
}

it('asks for the sum of the total line, in both files', function (array $totals, string $sentence) {
    $document = governorateDocument($totals);
    $html = app(GovernorateLetterRenderer::class)->html($document);

    expect(WordFile::texts(governorateWordBody($document)))->toContain($sentence)
        ->and(trim(strip_tags((string) str($html)->betweenFirst('<div class="request">', '</div>'))))->toBe($sentence);
})->with([
    'one currency' => [['200 شيكل'], 'نأمل منكم صرف مبلغ 200 شيكل لعدد 2 من الأعضاء الواردة أسماؤهم أدناه.'],
    'several currencies' => [['40 دولار', '300 شيكل'], 'نأمل منكم صرف مبلغ 40 دولار - 300 شيكل لعدد 2 من الأعضاء الواردة أسماؤهم أدناه.'],
    'no proposed amount' => [[], 'نأمل منكم صرف مساعدة مالية لعدد 2 من الأعضاء الواردة أسماؤهم أدناه.'],
]);

it('writes the total and the count in bold', function () {
    expect(governorateWordBody(governorateDocument(['200 شيكل'])))
        ->toContain('<w:b/><w:bCs/><w:rtl/></w:rPr><w:t xml:space="preserve">200 شيكل</w:t>')
        ->toContain('<w:b/><w:bCs/></w:rPr><w:t xml:space="preserve">2</w:t>');
});

it('writes the letter in the order of the PDF, with one table', function () {
    $body = governorateWordBody(governorateDocument(['200 شيكل'], 'ملاحظة تجريبية'));
    $texts = WordFile::texts($body);

    expect(array_slice($texts, 0, 7))->toBe([
        'التاريخ : 04-03-2030',
        'رقم الكتاب : 3/2030',
        'من: محافظة محافظة تجريبية',
        'إلى: لجنة الشؤون الاجتماعية',
        'الموضوع: مساعدة مالية',
        'نأمل منكم صرف مبلغ 200 شيكل لعدد 2 من الأعضاء الواردة أسماؤهم أدناه.',
        'ملاحظة : ملاحظة تجريبية',
    ])
        ->and($texts)->toContain('المبلغ المقترح')->toContain('100000001') // @fake-pii
        ->and(array_slice($texts, -2))->toBe(['مجموع المبلغ المقترح : 200 شيكل', 'حساب تجريبي'])
        ->and(substr_count($body, '<w:tbl>'))->toBe(1)
        ->and(substr_count($body, '<w:tblHeader/>'))->toBe(1);
});

it('leaves the amount column and the total line out of a letter without proposals', function () {
    $texts = implode("\n", WordFile::texts(governorateWordBody(governorateDocument([]))));

    expect($texts)->not->toContain('المبلغ المقترح');
});
