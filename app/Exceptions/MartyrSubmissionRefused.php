<?php

namespace App\Exceptions;

use RuntimeException;

/** The public form could not be saved: the record already used its one update, or it is gone. */
class MartyrSubmissionRefused extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The martyr record takes no update.');
    }
}
