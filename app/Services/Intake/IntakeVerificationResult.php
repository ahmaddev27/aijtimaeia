<?php

namespace App\Services\Intake;

use App\Enums\IntakeVerificationOutcome;

/** The answer of the public verification: only a verified result carries ids, and they are internal ids. */
final readonly class IntakeVerificationResult
{
    private function __construct(
        public IntakeVerificationOutcome $outcome,
        public ?int $ticketId = null,
        public ?int $personId = null,
    ) {}

    public static function verified(int $ticketId, int $personId): self
    {
        return new self(IntakeVerificationOutcome::Verified, $ticketId, $personId);
    }

    public static function failed(): self
    {
        return new self(IntakeVerificationOutcome::Failed);
    }

    public static function closed(): self
    {
        return new self(IntakeVerificationOutcome::Closed);
    }

    public function isVerified(): bool
    {
        return $this->outcome === IntakeVerificationOutcome::Verified;
    }
}
