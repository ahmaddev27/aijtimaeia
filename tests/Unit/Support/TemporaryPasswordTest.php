<?php

use App\Support\TemporaryPassword;
use Illuminate\Validation\Rules\Password;

it('generates a password that satisfies the password policy', function () {
    foreach (range(1, 50) as $ignored) {
        $password = TemporaryPassword::generate();

        expect(strlen($password))->toBe(TemporaryPassword::LENGTH)
            ->and($password)->toMatch('/[A-Za-z]/')
            ->and($password)->toMatch('/\d/')
            ->and(validator(['p' => $password], ['p' => Password::min(10)->letters()->numbers()])->passes())->toBeTrue();
    }
});

it('does not repeat itself', function () {
    expect(TemporaryPassword::generate())->not->toBe(TemporaryPassword::generate());
});
