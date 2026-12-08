<?php

namespace App\Http\Requests\ExternalCases;

class ViewExternalCaseBatchRequest extends ExternalCaseBatchRequest
{
    protected function ability(): string
    {
        return 'view';
    }
}
