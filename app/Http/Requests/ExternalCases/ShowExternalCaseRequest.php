<?php

namespace App\Http\Requests\ExternalCases;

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

    /** The service deletes a case that is in no batch only, so the button follows the same rule (the super admin passes the policy alone). */
    public function canDelete(): bool
    {
        return $this->externalCase()->isEditable()
            && (bool) $this->user()?->can('delete', $this->externalCase());
    }

    public function canPrint(): bool
    {
        return (bool) $this->user()?->can('print', $this->externalCase());
    }
}
