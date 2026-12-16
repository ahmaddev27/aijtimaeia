<?php

namespace App\Http\Requests\ExternalCases;

class EditExternalCaseRequest extends ExternalCaseRequest
{
    public function isEditable(): bool
    {
        return $this->externalCase()->isEditable();
    }

    protected function ability(): string
    {
        return 'update';
    }
}
