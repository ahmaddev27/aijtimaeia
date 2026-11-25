<?php

namespace App\Http\Requests\Admin\LetterSettings;

use App\Services\Settings\NextOutgoingNumberService;
use App\Support\NumericText;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class NextOutgoingNumberRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [NextOutgoingNumberService::FIELD => ['required', 'integer', 'min:1', 'max:99999999']];
    }

    /** The admin may type Hindi digits. */
    protected function prepareForValidation(): void
    {
        $value = $this->input(NextOutgoingNumberService::FIELD);

        if (is_string($value)) {
            $this->merge([NextOutgoingNumberService::FIELD => NumericText::sanitize($value)]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('letter_settings.attributes');
    }

    public function number(): int
    {
        return (int) $this->validated(NextOutgoingNumberService::FIELD);
    }
}
