<?php

namespace App\Http\Requests\Admin\Intake;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ToggleGovernorateIntakeRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['open' => ['required', 'boolean']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('intake.attributes');
    }

    public function open(): bool
    {
        return $this->boolean('open');
    }
}
