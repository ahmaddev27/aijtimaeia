<?php

use App\Services\Governorate\Cases\GovernorateCaseColumns;
use App\Services\Import\CaseStudies\CaseImportColumns;

it('matches the headers of the template in any order', function () {
    $headers = array_reverse(array_values(CaseImportColumns::HEADERS));
    $resolved = CaseImportColumns::resolve($headers);

    expect($resolved['errors'])->toBe([])
        ->and($resolved['map'][0])->toBe('case_description')
        ->and(array_values($resolved['map']))->toBe(array_reverse(array_keys(CaseImportColumns::HEADERS)));
});

it('matches a header after Arabic normalization', function () {
    $headers = array_values(CaseImportColumns::HEADERS);
    $headers[array_search('الاسم الرباعي', $headers, true)] = '  الإسم   الرباعي ';

    expect(CaseImportColumns::resolve($headers)['errors'])->toBe([]);
});

it('reports a missing required column without any cell text', function () {
    $headers = array_values(array_diff(CaseImportColumns::HEADERS, ['رقم الهوية']));
    $resolved = CaseImportColumns::resolve($headers);

    expect($resolved['errors'])->toHaveCount(1)
        ->and($resolved['errors'][0])->toContain('رقم الهوية');
});

it('lets the optional columns be missing', function () {
    $headers = array_map(fn (string $key): string => CaseImportColumns::HEADERS[$key], CaseImportColumns::REQUIRED);

    expect(CaseImportColumns::resolve($headers)['errors'])->toBe([]);
});

it('reports an unknown column by its position and never echoes its text', function () {
    $headers = [...array_values(CaseImportColumns::HEADERS), 'عمود غريب جدا'];
    $errors = CaseImportColumns::resolve($headers)['errors'];

    expect($errors)->toHaveCount(1)
        ->and($errors[0])->toContain('(S)')
        ->and($errors[0])->not->toContain('غريب');
});

it('reports a column that appears twice', function () {
    $headers = [...array_values(CaseImportColumns::HEADERS), 'رقم الهوية'];

    expect(CaseImportColumns::resolve($headers)['errors'])->toHaveCount(1);
});

it('names the spreadsheet columns the way Excel does', function () {
    expect(CaseImportColumns::letter(0))->toBe('A')
        ->and(CaseImportColumns::letter(25))->toBe('Z')
        ->and(CaseImportColumns::letter(26))->toBe('AA')
        ->and(CaseImportColumns::letter(701))->toBe('ZZ');
});

it('lists the template columns of the issue, in the template order', function () {
    expect(array_values(CaseImportColumns::HEADERS))->toBe([
        'رقم الهوية', 'الاسم الرباعي', 'الجنس', 'تاريخ الميلاد', 'الحالة الاجتماعية', 'رقم الجوال', 'العنوان', 'المحافظة',
        'القاطع', 'المنطقة', 'المهمة', 'عدد أفراد الأسرة', 'نوع السكن', 'حالة السكن', 'قيمة الإيجار', 'عملة الإيجار', 'وصف الحالة', 'الجهة المرسلة',
    ]);
});

it('asks for the sender column in the case-study template and tells an old file to get the new template', function () {
    $headers = array_values(array_diff(CaseImportColumns::HEADERS, ['الجهة المرسلة']));
    $errors = CaseImportColumns::resolve($headers)['errors'];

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
