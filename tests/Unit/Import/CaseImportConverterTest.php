<?php

use App\Enums\IdStatus;
use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Support\BusinessTime;
use App\Support\NationalId;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

/** A valid id that starts with zero, the one Excel turns into a shorter number. */
function idWithLeadingZero(): string
{
    do {
        $id = '0'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    } while (! NationalId::hasValidChecksum($id) || count_chars($id, 3) === $id[0]);

    return $id;
}

function hindiDigits(string $digits): string
{
    return strtr($digits, array_combine(str_split('0123456789'), mb_str_split('٠١٢٣٤٥٦٧٨٩')));
}

it('reads a national id given as a number, as text and in Hindi digits', function () {
    $id = FakeNationalId::withChecksum();

    foreach ([$id, (int) $id, (float) $id, hindiDigits($id), " $id "] as $cell) {
        $result = CaseImportConverter::nationalId($cell);

        expect($result->status)->toBe(IdStatus::Valid)->and($result->normalized)->toBe($id);
    }
});

it('puts back the leading zeros an id lost in Excel', function () {
    $id = idWithLeadingZero();

    expect(CaseImportConverter::nationalId((int) $id)->normalized)->toBe($id)
        ->and(CaseImportConverter::nationalId(ltrim($id, '0'))->normalized)->toBe($id);
});

it('keeps an id that fails the checksum as typed and flags a malformed one', function () {
    $bad = FakeNationalId::withChecksum(false);

    expect(CaseImportConverter::nationalId($bad)->status)->toBe(IdStatus::InvalidChecksum)
        ->and(CaseImportConverter::nationalId('12ab')->status)->toBe(IdStatus::InvalidFormat)
        ->and(CaseImportConverter::nationalId(null)->status)->toBe(IdStatus::Missing);
});

it('reads a phone with a lost leading zero and in Hindi digits', function () {
    $phone = FakePhone::local();

    foreach ([$phone, (int) $phone, (float) $phone, hindiDigits($phone), substr($phone, 1)] as $cell) {
        expect(CaseImportConverter::phone($cell)->value)->toBe($phone);
    }
});

it('refuses a phone that is not a mobile number and accepts an empty cell', function () {
    expect(CaseImportConverter::phone('12345')->failed())->toBeTrue()
        ->and(CaseImportConverter::phone('هاتف')->failed())->toBeTrue()
        ->and(CaseImportConverter::phone(null)->value)->toBeNull()
        ->and(CaseImportConverter::phone('  ')->failed())->toBeFalse();
});

it('reads a date cell, an Excel serial number and dd-mm-yyyy text', function () {
    expect(CaseImportConverter::date(new DateTimeImmutable('1990-03-15'))->value)->toBe('1990-03-15')
        ->and(CaseImportConverter::date(32947)->value)->toBe('1990-03-15')
        ->and(CaseImportConverter::date('15-03-1990')->value)->toBe('1990-03-15')
        ->and(CaseImportConverter::date('5/3/1990')->value)->toBe('1990-03-05')
        ->and(CaseImportConverter::date(hindiDigits('15-03-1990'))->value)->toBe('1990-03-15');
});

it('refuses a date that is impossible, too old or in the future', function () {
    $tomorrow = BusinessTime::today()->addDay()->format('d-m-Y');

    foreach (['31-02-1990', '1990-03-15', '01-01-1899', $tomorrow, 'غير تاريخ', true] as $cell) {
        expect(CaseImportConverter::date($cell)->failed())->toBeTrue();
    }

    expect(CaseImportConverter::date(null)->value)->toBeNull();
});

it('matches the lists by their Arabic label after normalization', function () {
    expect(CaseImportConverter::gender(' ذكر ')->value)->toBe('male')
        ->and(CaseImportConverter::gender('أنثى')->value)->toBe('female')
        ->and(CaseImportConverter::gender('انثى')->value)->toBe('female')
        ->and(CaseImportConverter::maritalStatus('متزوجة')->value)->toBe('married')
        ->and(CaseImportConverter::maritalStatus('آنسة')->value)->toBe('single')
        ->and(CaseImportConverter::maritalStatus('مطلق/ة')->value)->toBe('divorced')
        ->and(CaseImportConverter::housingType('إيجار')->value)->toBe('rented')
        ->and(CaseImportConverter::housingType('نازح - خيمة')->value)->toBe('displaced_tent')
        ->and(CaseImportConverter::currency('شيكل')->value)->toBe('ILS')
        ->and(CaseImportConverter::currency('usd')->value)->toBe('USD');
});

it('refuses a value that is not in the list and accepts an empty cell', function () {
    expect(CaseImportConverter::gender('غير معروف')->failed())->toBeTrue()
        ->and(CaseImportConverter::housingType(12)->failed())->toBeTrue()
        ->and(CaseImportConverter::currency('')->value)->toBeNull();
});

it('reads the family size as a whole number from 1 to 99', function () {
    expect(CaseImportConverter::familySize(5)->value)->toBe(5)
        ->and(CaseImportConverter::familySize(5.0)->value)->toBe(5)
        ->and(CaseImportConverter::familySize(hindiDigits('12'))->value)->toBe(12);

    foreach ([0, 100, 2.5, 'خمسة', -3] as $cell) {
        expect(CaseImportConverter::familySize($cell)->failed())->toBeTrue();
    }
});

it('reads an amount with at most two decimals and refuses the rest', function () {
    expect(CaseImportConverter::amount(500)->value)->toBe('500.00')
        ->and(CaseImportConverter::amount('1,250.5')->value)->toBe('1250.50')
        ->and(CaseImportConverter::amount('٣٠٠٫٧٥')->value)->toBe('300.75');

    foreach ([0, -5, 10.123, 'مبلغ', 1.0e12] as $cell) {
        expect(CaseImportConverter::amount($cell)->failed())->toBeTrue();
    }
});

it('trims text, drops the float noise of a number and enforces the length', function () {
    expect(CaseImportConverter::text('  وصف  ', 10)->value)->toBe('وصف')
        ->and(CaseImportConverter::text(42.0, 10)->value)->toBe('42')
        ->and(CaseImportConverter::text(null, 10)->value)->toBeNull()
        ->and(CaseImportConverter::text(str_repeat('ا', 11), 10)->failed())->toBeTrue()
        ->and(CaseImportConverter::text(true, 10)->failed())->toBeTrue();
});
