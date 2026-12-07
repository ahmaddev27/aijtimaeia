<?php

namespace App\Http\Requests\ExternalCases;

class PrintExternalCaseRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'print';
    }
}
