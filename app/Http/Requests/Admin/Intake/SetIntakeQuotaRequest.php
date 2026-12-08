<?php

namespace App\Http\Requests\Admin\Intake;

class SetIntakeQuotaRequest extends IntakeScopeRequest
{
    public function rules(): array
    {
        return parent::rules() + ['quota' => ['required', 'integer', 'min:0', 'max:65535']];
    }

    public function quota(): int
    {
        return (int) $this->validated('quota');
    }
}
