<?php

namespace App\Http\Requests\ExternalCases;

use App\Enums\ExternalCaseStatus;

class ShowExternalCaseRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'view';
    }

    public function canUpdate(): bool
    {
        return (bool) $this->user()?->can('update', $this->externalCase());
    }

    /** The service deletes a pending request only, so the button follows the same rule (the super admin passes the policy alone). */
    public function canDelete(): bool
    {
        return $this->externalCase()->status === ExternalCaseStatus::PendingGovernorate
            && (bool) $this->user()?->can('delete', $this->externalCase());
    }

    public function canPrint(): bool
    {
        return (bool) $this->user()?->can('print', $this->externalCase());
    }
}
