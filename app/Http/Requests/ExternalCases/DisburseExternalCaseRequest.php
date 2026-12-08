<?php

namespace App\Http\Requests\ExternalCases;

/** «تم الصرف» for a humanitarian case: no body, the amount and currency are the case's own. */
class DisburseExternalCaseRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'disburse';
    }
}
