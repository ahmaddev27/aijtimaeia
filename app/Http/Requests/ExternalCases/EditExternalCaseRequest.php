<?php

namespace App\Http\Requests\ExternalCases;

class EditExternalCaseRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'update';
    }
}
