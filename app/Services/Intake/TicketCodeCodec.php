<?php

namespace App\Services\Intake;

use App\Exceptions\TicketKeyMissingException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The only place a ticket number is created, hashed or encrypted. The number is six digits; the database keeps its
 * HMAC (for the lookup) and its Crypt copy (so an administrator can view or export it). A number is never logged,
 * cached or audited, so nothing here returns it except to the caller that asked for it.
 */
class TicketCodeCodec
{
    public const DIGITS = 6;

    private const MIN_KEY_LENGTH = 32;

    public function generate(): string
    {
        return str_pad((string) random_int(0, 10 ** self::DIGITS - 1), self::DIGITS, '0', STR_PAD_LEFT);
    }

    public function isWellFormed(string $code): bool
    {
        return preg_match('/^\d{'.self::DIGITS.'}$/D', $code) === 1;
    }

    public function hash(string $code): string
    {
        return hash_hmac('sha256', $code, $this->key());
    }

    public function encrypt(string $code): string
    {
        return Crypt::encryptString($code);
    }

    /** @throws DecryptException a value that was not written by encrypt() or under another APP_KEY */
    public function decrypt(string $payload): string
    {
        return Crypt::decryptString($payload);
    }

    /** @throws TicketKeyMissingException when the secret is missing or too short: a weak key would make the numbers guessable offline */
    private function key(): string
    {
        $key = (string) config('intake.ticket_key');

        if (strlen($key) < self::MIN_KEY_LENGTH) {
            throw new TicketKeyMissingException(self::MIN_KEY_LENGTH);
        }

        return $key;
    }
}
