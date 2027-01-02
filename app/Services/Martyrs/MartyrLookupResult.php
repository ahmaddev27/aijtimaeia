<?php

namespace App\Services\Martyrs;

/** The answer to a typed national id: the record to open, or the one text to show. */
final readonly class MartyrLookupResult
{
    private function __construct(public ?int $martyrId, public ?string $message) {}

    public static function open(int $martyrId): self
    {
        return new self($martyrId, null);
    }

    public static function refused(string $message): self
    {
        return new self(null, $message);
    }
}
