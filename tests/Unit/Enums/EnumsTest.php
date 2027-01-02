<?php

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\IdStatus;
use App\Enums\ImportRunStatus;
use App\Enums\MaritalStatus;
use App\Enums\PersonSource;
use App\Enums\RoleSource;

dataset('enums', [
    IdStatus::class => [IdStatus::class, ['valid', 'invalid_checksum', 'invalid_format', 'missing']],
    PersonSource::class => [PersonSource::class, ['import', 'manual', 'social']],
    Gender::class => [Gender::class, ['male', 'female']],
    MaritalStatus::class => [MaritalStatus::class, ['married', 'single', 'widowed', 'divorced']],
    DataReviewStatus::class => [DataReviewStatus::class, ['open', 'resolved', 'dismissed']],
    RoleSource::class => [RoleSource::class, ['main', 'allowance', 'leadership', 'councils', 'manual']],
    ImportRunStatus::class => [ImportRunStatus::class, ['running', 'completed', 'failed']],
    CaseStudyStatus::class => [CaseStudyStatus::class, ['pending', 'disbursed', 'rejected']],
    HousingType::class => [HousingType::class, ['owned', 'rented', 'displaced_tent', 'displaced_shelter', 'hosted_by_relatives', 'destroyed']],
    Currency::class => [Currency::class, ['USD', 'ILS']],
    DataReviewType::class => [DataReviewType::class, [
        'name_conflict', 'duplicate_id_different_name', 'governorate_conflict', 'sector_conflict', 'region_conflict',
        'phone_conflict', 'gender_conflict', 'invalid_id', 'missing_id', 'lookup_unresolved', 'manual_edit_kept',
    ]],
]);

it('is a string backed enum with the documented values', function (string $enum, array $values) {
    expect(array_map(fn ($case) => $case->value, $enum::cases()))->toBe($values);
})->with('enums');

it('gives every case a non-empty Arabic label', function (string $enum) {
    foreach ($enum::cases() as $case) {
        expect($case->label())->not->toBe('')->and($case->label())->toMatch('/\p{Arabic}/u');
    }
})->with('enums');

it('flags every id status except valid as needing review', function () {
    expect(IdStatus::Valid->needsReview())->toBeFalse()
        ->and(IdStatus::InvalidChecksum->needsReview())->toBeTrue()
        ->and(IdStatus::InvalidFormat->needsReview())->toBeTrue()
        ->and(IdStatus::Missing->needsReview())->toBeTrue();
});

it('words the marital status by gender', function () {
    expect(MaritalStatus::Single->label(Gender::Male))->toBe('أعزب')
        ->and(MaritalStatus::Single->label(Gender::Female))->toBe('آنسة')
        ->and(MaritalStatus::Single->label())->toBe('أعزب/آنسة')
        ->and(MaritalStatus::Widowed->label(Gender::Female))->toBe('أرملة')
        ->and(MaritalStatus::Married->label())->toBe('متزوج/ة');
});
