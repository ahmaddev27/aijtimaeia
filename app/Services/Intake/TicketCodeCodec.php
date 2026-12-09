<?php

namespace App\Services\Intake;

use App\Exceptions\TicketKeyMissingException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * The only place a ticket number is created, hashed or encrypted. A new number has `intake.code_digits` digits (10 by default, never fewer than 8); numbers issued with fewer digits stay valid; the database keeps its
 * HMAC (for the lookup) and its Crypt copy (so an administrator can view or export it). A number is never logged,
 * cached or audited, so nothing here returns it except to the caller that asked for it.
 */
class TicketCodeCodec
{
    public const MIN_DIGITS = 8;

    private const MIN_KEY_LENGTH = 32;

    /** The length of a new number: from the configuration (10 by default), never shorter than 8, so a setting can only lengthen it. */
    public function digits(): int
    {
        return max(self::MIN_DIGITS, (int) config('intake.code_digits'));
    }

    public function generate(): string
    {
        return str_pad((string) random_int(0, 10 ** $this->digits() - 1), $this->digits(), '0', STR_PAD_LEFT);
    }

    /** A number of the right length that matches no ticket, for the reads of a malformed input. */
    public function standIn(): string
    {
        return str_repeat('0', $this->digits());
    }

    /** From 8 digits up to the configured length: a ticket issued before the length grew still verifies. */
    public function isWellFormed(string $code): bool
    {
        return preg_match('/^\d{'.self::MIN_DIGITS.','.$this->digits().'}$/D', $code) === 1;
    }

    public function hash(string $code): string
    {
        return hash_hmac('sha256', $code, $this->key());
    }

    /** The HMAC of a normalised national id, under the same secret, for counting failures without keeping the id. */
    public function hashIdentity(string $nationalId): string
    {
        return hash_hmac('sha256', 'national-id|'.$nationalId, $this->key());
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
