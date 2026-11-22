<?php

use App\Enums\Contracts\HasArabicLabel;

arch('every enum implements the Arabic label contract')
    ->expect('App\\Enums')
    ->toImplement(HasArabicLabel::class)
    ->ignoring('App\\Enums\\Contracts');

it('returns an Arabic label for every case of every enum', function () {
    $labels = [];
    // app/Enums also holds the HasArabicLabel contract, which has no cases().
    foreach (array_filter(appClasses('Enums', 'App\\Enums'), 'enum_exists') as $enum) {
        foreach ($enum::cases() as $case) {
            $labels[] = $case->label();
        }
    }

    expect(array_filter($labels, fn (string $label) => ! preg_match('/\p{Arabic}/u', $label)))->toBe([]);
});
