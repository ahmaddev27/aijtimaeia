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

    /** Any status may be deleted: the permission and the governorate are the whole rule. */
    public function canDelete(): bool
    {
        return (bool) $this->user()?->can('delete', $this->externalCase());
    }

    public function canPrint(): bool
    {
        return (bool) $this->user()?->can('print', $this->externalCase());
    }
}
