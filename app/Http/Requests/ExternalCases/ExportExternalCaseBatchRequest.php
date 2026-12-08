<?php

namespace App\Http\Requests\ExternalCases;

class ExportExternalCaseBatchRequest extends ExternalCaseBatchRequest
{
    protected function ability(): string
    {
        return 'export';
    }
}
