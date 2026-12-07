<?php

namespace App\Http\Requests\ExternalCases;

use App\Enums\ExternalCaseStatus;

class EditExternalCaseRequest extends ExternalCaseRequest
{
    public function isPending(): bool
    {
        return $this->externalCase()->status === ExternalCaseStatus::PendingGovernorate;
    }

    protected function ability(): string
    {
        return 'update';
    }
}
