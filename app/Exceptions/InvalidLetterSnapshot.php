<?php

namespace App\Exceptions;

use App\Models\CaseStudy;
use RuntimeException;

/**
 * The person data frozen on a study is missing a value the letter needs. Never carries personal data:
 * only the study id and the snapshot key.
 */
class InvalidLetterSnapshot extends RuntimeException
{
    public static function for(CaseStudy $study, string $key): self
    {
        return new self("The person snapshot of case study {$study->id} has a missing or invalid '{$key}'; the letter was not made.");
    }
}
