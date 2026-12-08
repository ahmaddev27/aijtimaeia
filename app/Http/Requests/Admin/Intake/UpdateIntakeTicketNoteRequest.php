<?php

namespace App\Http\Requests\Admin\Intake;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateIntakeTicketNoteRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['note' => ['nullable', 'string', 'max:200']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('intake.attributes');
    }

    public function note(): ?string
    {
        return $this->validated('note');
    }
}
