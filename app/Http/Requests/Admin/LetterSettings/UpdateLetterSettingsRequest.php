<?php

namespace App\Http\Requests\Admin\LetterSettings;

use App\Services\SettingsService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLetterSettingsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'signatory_name' => ['required', 'string', 'max:150'],
            'recipient_name' => ['required', 'string', 'max:150'],
            'recipient_title' => ['nullable', 'string', 'max:150'],
            'second_signatory_name' => ['nullable', 'string', 'max:150'],
            'second_signatory_title' => ['nullable', 'string', 'max:150'],
            'header_mode' => ['required', Rule::in(['blank', 'image']), $this->imageRequiredForImageMode()],
            'paper_size' => ['required', Rule::in(['A4', 'A5'])],
            'max_pdf_rows' => ['required', 'integer', 'between:100,5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('letter_settings.attributes');
    }

    /**
     * The validated input under its setting keys, ready for SettingsService::update().
     *
     * @return array<string, mixed>
     */
    public function settingValues(): array
    {
        return [
            SettingsService::SIGNATORY_NAME => (string) $this->validated('signatory_name'),
            SettingsService::RECIPIENT_NAME => (string) $this->validated('recipient_name'),
            SettingsService::RECIPIENT_TITLE => (string) $this->validated('recipient_title', ''),
            SettingsService::SECOND_SIGNATORY_NAME => (string) $this->validated('second_signatory_name', ''),
            SettingsService::SECOND_SIGNATORY_TITLE => (string) $this->validated('second_signatory_title', ''),
            SettingsService::HEADER_MODE => (string) $this->validated('header_mode'),
            SettingsService::PAPER_SIZE => (string) $this->validated('paper_size'),
            SettingsService::MAX_PDF_ROWS => (int) $this->validated('max_pdf_rows'),
        ];
    }

    private function imageRequiredForImageMode(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === 'image' && app(SettingsService::class)->headerImage() === null) {
                $fail(__('letter_settings.messages.image_missing'));
            }
        };
    }
}
