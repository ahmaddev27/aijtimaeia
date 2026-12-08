<?php

use App\Services\Intake\TicketCodeCodec;
use Tests\Support\IntakeTestKit;

beforeEach(fn () => IntakeTestKit::useKey());

it('draws numbers of exactly ten digits by default, zero padded', function () {
    $codec = new TicketCodeCodec;

    foreach (range(1, 300) as $ignored) {
        expect($codec->generate())->toMatch('/^\d{10}$/');
    }
});

it('draws different numbers', function () {
    $codec = new TicketCodeCodec;
    $codes = array_map(fn () => $codec->generate(), range(1, 200));

    expect(count(array_unique($codes)))->toBeGreaterThan(150);
});

it('recognises eight digits up to the configured length as well formed, so old tickets still verify', function () {
    $codec = new TicketCodeCodec;

    expect($codec->isWellFormed('00012300'))->toBeTrue()
        ->and($codec->isWellFormed('0001230012'))->toBeTrue()
        ->and($codec->isWellFormed('12345'))->toBeFalse()
        ->and($codec->isWellFormed('123456'))->toBeFalse()
        ->and($codec->isWellFormed('1234567'))->toBeFalse()
        ->and($codec->isWellFormed('12345678901'))->toBeFalse()
        ->and($codec->isWellFormed('12a456'))->toBeFalse()
        ->and($codec->isWellFormed("123456\n"))->toBeFalse();
});

it('hashes with HMAC-SHA256 under the dedicated key, not the plain digest', function () {
    $codec = new TicketCodeCodec;

    expect($codec->hash('12345600'))->toBe(hash_hmac('sha256', '12345600', IntakeTestKit::KEY))
        ->and($codec->hash('12345600'))->toHaveLength(64)
        ->and($codec->hash('12345600'))->not->toBe(hash('sha256', '12345600'))
        ->and($codec->hash('12345600'))->not->toBe($codec->hash('12345700'));
});

it('changes the hash when the key changes', function () {
    $codec = new TicketCodeCodec;
    $before = $codec->hash('12345600');

    config(['intake.ticket_key' => str_repeat('z', 40)]);

    expect($codec->hash('12345600'))->not->toBe($before);
});

it('encrypts so the payload holds no plain number and decrypts back', function () {
    $codec = new TicketCodeCodec;
    $payload = $codec->encrypt('04821300');

    expect($payload)->not->toContain('04821300')
        ->and($codec->decrypt($payload))->toBe('04821300')
        ->and($codec->encrypt('04821300'))->not->toBe($payload);
});

it('refuses to hash when the key is missing or too short', function (?string $key) {
    config(['intake.ticket_key' => $key]);

    expect(fn () => (new TicketCodeCodec)->hash('12345600'))->toThrow(RuntimeException::class, 'INTAKE_TICKET_KEY');
})->with([null, '', 'short-key']);

it('does not need the key to draw or check the format', function () {
    config(['intake.ticket_key' => null]);
    $codec = new TicketCodeCodec;

    expect($codec->generate())->toMatch('/^\d{10}$/')->and($codec->isWellFormed('12345600'))->toBeTrue();
});
