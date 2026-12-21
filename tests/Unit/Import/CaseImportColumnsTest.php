<?php

use App\Enums\CaseImportType;
use App\Services\Governorate\Cases\GovernorateCaseColumns;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\CaseImportMode;
use App\Support\BusinessTime;
use Tests\Support\CaseImportWorkbook as Book;

it('matches the headers of the template in any order', function () {
    $resolved = CaseImportColumns::resolve(array_reverse(Book::headers()));

    expect($resolved['errors'])->toBe([])
        ->and($resolved['map'][0])->toBe('marital_status')
        ->and(array_values($resolved['map']))->toBe(array_reverse(CaseImportColumns::TEMPLATE));
});

it('matches a header after Arabic normalization', function () {
    $headers = Book::headers();
    $headers[array_search('الاسم الرباعي', $headers, true)] = '  الإسم   الرباعي ';

    expect(CaseImportColumns::resolve($headers)['errors'])->toBe([]);
});

it('reports a missing required column without any cell text', function () {
    $resolved = CaseImportColumns::resolve(array_values(array_diff(Book::headers(), ['رقم الهوية'])));

    expect($resolved['errors'])->toHaveCount(1)
        ->and($resolved['errors'][0])->toContain('رقم الهوية');
});

it('lets the optional columns be missing from a file of pending studies', function () {
    $pending = new CaseImportMode(CaseImportType::Pending);
    $headers = array_map(fn (string $key): string => CaseImportColumns::HEADERS[$key], CaseImportColumns::requiredFor($pending));

    expect(CaseImportColumns::resolve($headers, null, CaseImportColumns::requiredFor($pending))['errors'])->toBe([]);
});

it('asks a file of disbursed studies for the amount and the currency', function () {
    $disbursed = new CaseImportMode(CaseImportType::Disbursed, '2026-02-10');
    $headers = array_values(array_diff(Book::headers(), ['المبلغ', 'العملة']));
    $errors = CaseImportColumns::resolve($headers, null, CaseImportColumns::requiredFor($disbursed))['errors'];

    expect($errors)->toHaveCount(2)
        ->and($errors[0])->toContain('المبلغ')
        ->and($errors[1])->toContain('العملة');
});

it('reports an unknown column by its position and never echoes its text', function () {
    $errors = CaseImportColumns::resolve([...Book::headers(), 'عمود غريب جدا'])['errors'];

    expect($errors)->toHaveCount(1)
        ->and($errors[0])->toContain('(K)')
        ->and($errors[0])->not->toContain('غريب');
});

it('reports a column that appears twice', function () {
    expect(CaseImportColumns::resolve([...Book::headers(), 'رقم الهوية'])['errors'])->toHaveCount(1);
});

it('names the spreadsheet columns the way Excel does', function () {
    expect(CaseImportColumns::letter(0))->toBe('A')
        ->and(CaseImportColumns::letter(25))->toBe('Z')
        ->and(CaseImportColumns::letter(26))->toBe('AA')
        ->and(CaseImportColumns::letter(701))->toBe('ZZ');
});

it('lists the ten columns of the owner request, in the template order A to J', function () {
    expect(Book::headers())->toBe([
        'الاسم الرباعي', 'رقم الهوية', 'رقم الجوال', 'المبلغ', 'العملة',
        'المحافظة', 'جهة الصرف', 'الجهة المرسلة', 'الجنس', 'الحالة الاجتماعية',
    ]);
});

it('refuses a file with a column of the old template in one clear message', function () {
    $errors = CaseImportColumns::resolve([...Book::headers(), 'وصف الحالة', 'القاطع'])['errors'];

    expect($errors)->toHaveCount(1)
        ->and($errors[0])->toContain('نزّل النموذج الجديد')
        ->and($errors[0])->not->toContain('(K)');
});

it('asks for the sender column in the case-study template and tells an old file to get the new template', function () {
    $errors = CaseImportColumns::resolve(array_values(array_diff(Book::headers(), ['الجهة المرسلة'])))['errors'];

    expect($errors)->toHaveCount(1)
        ->and($errors[0])->toContain('الجهة المرسلة')->toContain('نزّل النموذج الجديد');
});

it('does not ask the governorate template for the sender column', function () {
    $headers = array_values(array_intersect_key(CaseImportColumns::HEADERS, array_flip(GovernorateCaseColumns::KEYS)));
    $resolved = CaseImportColumns::resolve($headers, GovernorateCaseColumns::KEYS, GovernorateCaseColumns::REQUIRED);

    expect($resolved['errors'])->toBe([])
        ->and(array_values($resolved['map']))->not->toContain('sender')
        ->and(GovernorateCaseColumns::KEYS)->not->toContain('sender')->and(GovernorateCaseColumns::REQUIRED)->not->toContain('sender');
});

it('ties the confirmation token to the file, the type and the day', function () {
    $hash = str_repeat('a', 64);
    $token = (new CaseImportMode(CaseImportType::Disbursed, '2026-02-10'))->token($hash);

    expect($token)->toMatch('/^[0-9a-f]{64}$/')
        ->and((new CaseImportMode(CaseImportType::Disbursed, '2026-02-10'))->token($hash))->toBe($token)
        ->and((new CaseImportMode(CaseImportType::Disbursed, '2026-02-11'))->token($hash))->not->toBe($token)
        ->and((new CaseImportMode(CaseImportType::Pending))->token($hash))->not->toBe($token)
        ->and((new CaseImportMode(CaseImportType::Disbursed, '2026-02-10'))->token(str_repeat('b', 64)))->not->toBe($token);
});

it('places the disbursement at midday of the chosen day in the business zone', function () {
    $at = (new CaseImportMode(CaseImportType::Disbursed, '2026-02-10'))->disbursedAt();

    expect(BusinessTime::fromUtc($at)->toDateString())->toBe('2026-02-10');
});
