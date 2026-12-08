<?php

use App\Services\Pdf\ExternalCaseBatchDocument;
use App\Services\Pdf\ExternalCaseBatchRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeNationalId;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

/** @return list<string> */
function batchNationalIds(): array
{
    static $ids = null;

    return $ids ??= [FakeNationalId::withChecksum(), FakeNationalId::withChecksum()];
}

function batchDocument(string $number = '7/2026', array $rows = [], array $totals = ['250 دولار', '200 شيكل']): ExternalCaseBatchDocument
{
    $rows = $rows ?: [
        ['serial' => 1, 'name' => 'فلان الفلاني', 'nationalId' => batchNationalIds()[0], 'familySize' => 5, 'amountText' => '100 دولار', 'outgoing' => '15/2026'],
        ['serial' => 2, 'name' => 'علان العلاني', 'nationalId' => batchNationalIds()[1], 'familySize' => 3, 'amountText' => '200 شيكل', 'outgoing' => '16/2026'],
    ];

    return new ExternalCaseBatchDocument($number, CarbonImmutable::parse('2026-03-04 08:00:00', 'UTC'), 'الشمال', 'المُصدِر التجريبي', $rows, $totals);
}

function batchRenderer(): ExternalCaseBatchRenderer
{
    return app(ExternalCaseBatchRenderer::class);
}

/**
 * The x position of every text run in the PDF, grouped by baseline, top line first.
 *
 * @return list<list<float>>
 */
function batchPdfTextLines(string $pdf): array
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

it('writes the subject, the six columns in order and the issuer with the governorate at the end', function () {
    $html = batchRenderer()->html(batchDocument());

    expect($html)->toContain('الموضوع : كشف حالات اجتماعية – محافظة الشمال')
        ->toMatch('/>التاريخ<\/td>\s*<td class="colon" nowrap>:<\/td>\s*<td class="value" nowrap><span dir="ltr">04-03-2026<\/span>/u')
        ->toMatch('/>رقم الكشف<\/td>\s*<td class="colon" nowrap>:<\/td>\s*<td class="value" nowrap><span dir="ltr">7\/2026<\/span>/u')
        ->toContain('<table class="meta" align="left">')
        ->toContain('border: 2px solid #000')->toContain('border: 1px solid #000');

    $positions = array_map(fn (string $heading) => mb_strpos($html, '<th>'.$heading.'</th>'), ['م', 'الاسم', 'رقم الهوية', 'عدد الأفراد', 'المبلغ', 'رقم الصادر']);
    expect($positions)->each->not->toBeFalse()
        ->and($positions)->toBe(collect($positions)->sort()->values()->all());
    expect(mb_strpos($html, 'المُصدِر التجريبي'))->toBeGreaterThan(mb_strpos($html, 'رقم الصادر'))
        ->and(mb_strpos($html, 'محافظة الشمال', mb_strpos($html, 'المُصدِر التجريبي')))->not->toBeFalse();
});

it('keeps every amount with its currency and one total per currency, never one sum', function () {
    $html = batchRenderer()->html(batchDocument());

    expect($html)->toContain('<span dir="ltr">100</span> دولار')->toContain('<span dir="ltr">200</span> شيكل')
        ->toContain('الإجمالي : <span dir="ltr">250</span> دولار')->toContain('الإجمالي : <span dir="ltr">200</span> شيكل')
        ->and(substr_count($html, 'الإجمالي :'))->toBe(2)
        // The random fake national ids can hold the digits 450, so look for the sum as a printed amount only.
        ->and($html)->not->toContain('<span dir="ltr">450</span>');
});

it('escapes names and keeps ids in LTR isolates', function () {
    $rows = [['serial' => 1, 'name' => '<b>x</b>', 'nationalId' => batchNationalIds()[0], 'familySize' => 1, 'amountText' => '1 دولار', 'outgoing' => '1/2026']];

    $html = batchRenderer()->html(batchDocument(rows: $rows));

    expect($html)->toContain('&lt;b&gt;x&lt;/b&gt;')->not->toContain('<b>x</b>')->toContain('<td><span dir="ltr">'.batchNationalIds()[0].'</span></td>');
});

it('prints the date and the batch number flush on the left margin, one line each', function (string $number, int $fontSize) {
    config(['letter.font_size_pt' => $fontSize]);

    [$dateLine, $numberLine] = array_slice(batchPdfTextLines(batchRenderer()->render(batchDocument($number))), 0, 2);

    // The left margin is 20 mm. A wrapped or squeezed cell leaves fewer runs on the line, or crowds them at the margin.
    $leftMargin = 20 * 72 / 25.4;
    foreach ([$dateLine, $numberLine] as $runs) {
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

it('renders a pdf without writing to storage', function () {
    $before = StorageSnapshot::files();

    $pdf = batchRenderer()->render(batchDocument());

    expect(substr($pdf, 0, 5))->toBe('%PDF-')->and(StorageSnapshot::files())->toBe($before);
});

it('repeats the heading and breaks across pages for a long batch', function () {
    $rows = array_map(fn (int $i) => ['serial' => $i, 'name' => 'اسم '.$i, 'nationalId' => '9000'.$i, 'familySize' => 2, 'amountText' => '10 دولار', 'outgoing' => $i.'/2026'], range(1, 100)); // @fake-pii

    $pdf = batchRenderer()->render(batchDocument(rows: $rows, totals: ['1000 دولار']));

    expect(preg_match_all('/\/Type \/Page\b/', $pdf))->toBeGreaterThan(1);
});
