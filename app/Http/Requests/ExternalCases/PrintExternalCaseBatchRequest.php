<?php

namespace App\Http\Requests\ExternalCases;

class PrintExternalCaseBatchRequest extends ExternalCaseBatchRequest
{
    protected function ability(): string
    {
        return 'print';
    }
}
