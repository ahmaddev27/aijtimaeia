<?php

namespace App\Exceptions;

use RuntimeException;

/** The public form could not be saved: the ticket is no longer usable, or the governorate stopped taking requests. */
class IntakeSubmissionRefused extends RuntimeException
{
    private function __construct(public readonly bool $closed)
    {
        parent::__construct($closed ? 'Intake is closed.' : 'The ticket can no longer be used.');
    }

    public static function invalid(): self
    {
        return new self(false);
    }

    public static function closed(): self
    {
        return new self(true);
    }
}
