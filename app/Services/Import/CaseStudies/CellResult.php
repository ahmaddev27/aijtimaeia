<?php

namespace App\Services\Import\CaseStudies;

/** The outcome of converting one cell: the value (null for an empty cell) or an Arabic error message. */
final readonly class CellResult
{
    private function __construct(
        public mixed $value,
        public ?string $error,
    ) {}

    public static function ok(mixed $value): self
    {
        return new self($value, null);
    }

    public static function fail(string $message): self
    {
        return new self(null, $message);
    }

    public function failed(): bool
    {
        return $this->error !== null;
    }
}
