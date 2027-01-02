<?php

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Enums\MartyrRank;
use App\Services\Martyrs\Import\MartyrValueParser;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

it('maps every marital spelling of the lists', function (string $text, ?MaritalStatus $status) {
    expect(MartyrValueParser::maritalStatus($text))->toBe($status);
})->with([
    ['متزوج', MaritalStatus::Married], ['متزوجة', MaritalStatus::Married],
    ['اعزب', MaritalStatus::Single], ['أعزب', MaritalStatus::Single], ['انسة', MaritalStatus::Single], ['أنسة', MaritalStatus::Single],
    ['مطلق', MaritalStatus::Divorced], ['مطلقة', MaritalStatus::Divorced], ['منفصلة', MaritalStatus::Divorced],
    ['ارمل', MaritalStatus::Widowed], ['أرملة', MaritalStatus::Widowed],
    ['', null], ['غير ذلك', null],
]);

it('takes the gender only from a form that decides it', function (string $marital, string $status, string $relation, ?Gender $gender) {
    expect(MartyrValueParser::gender($marital, $status, $relation))->toBe($gender);
})->with([
    ['متزوجة', '', '', Gender::Female],
    ['', 'شهيدة', '', Gender::Female],
    ['', '', 'زوجها', Gender::Female],
    ['', '', 'والدها', Gender::Female],
    ['', '', 'زوجته', Gender::Male],
    ['متزوج', 'شهيد', 'أخوه', null],
]);

it('gives a rank only to an exact title and keeps any other one', function () {
    expect(MartyrValueParser::rank('امين سر شعبه'))->toBe([MartyrRank::SectionSecretary, null])
        ->and(MartyrValueParser::rank('عضو منطقة سابق'))->toBe([MartyrRank::Other, 'عضو منطقة سابق'])
        ->and(MartyrValueParser::rank('  '))->toBe([null, null]);
});

it('keeps an id as typed even when it is wrong', function () {
    $wrong = FakeNationalId::withChecksum(false);

    expect(MartyrValueParser::nationalId($wrong))->toBe([$wrong, IdStatus::InvalidChecksum])
        ->and(MartyrValueParser::nationalId('1234'))->toBe(['1234', IdStatus::InvalidFormat]) // @fake-pii
        ->and(MartyrValueParser::nationalId('بدون'))->toBe([null, IdStatus::InvalidFormat])
        ->and(MartyrValueParser::nationalId(0))->toBe([null, IdStatus::InvalidFormat])
        ->and(MartyrValueParser::nationalId(str_repeat('0', 9)))->toBe([null, IdStatus::InvalidFormat])
        ->and(MartyrValueParser::nationalId(''))->toBe([null, IdStatus::Missing]);
});

it('restores the leading zero of a phone and keeps an unreadable one', function () {
    $phone = FakePhone::local();

    expect(MartyrValueParser::phones((int) $phone))->toBe([$phone, null, true])
        ->and(MartyrValueParser::phones('1234'))->toBe(['1234', null, false])
        ->and(MartyrValueParser::phones(null))->toBe([null, null, true]);
});
