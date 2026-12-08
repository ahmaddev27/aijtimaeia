<?php

namespace App\Http\Requests\ExternalCases;

class DestroyExternalCaseRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'delete';
    }
}
