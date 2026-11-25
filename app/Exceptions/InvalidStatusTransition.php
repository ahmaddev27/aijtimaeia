<?php

namespace App\Exceptions;

use App\Enums\CaseStudyStatus;
use Illuminate\Validation\ValidationException;

/**
 * A status change the SRS table does not allow, or one that arrives after another request already made it (a double
 * click). It is a validation error so every caller gets an Arabic 422 (or the form's error bag) that names the
 * study's current status.
 */
class InvalidStatusTransition extends ValidationException
{
    public static function currently(CaseStudyStatus $current): static
    {
        return static::withMessages([
            'status' => __('disbursements.errors.invalid_transition', ['status' => $current->label()]),
        ]);
    }
}
