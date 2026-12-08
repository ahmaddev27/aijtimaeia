<?php

namespace App\Http\Requests\IncomingLetters;

use App\Enums\LetterStatus;
use App\Services\Governorate\IncomingLetterFilters;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The committee's list of received letters: the permission is the route's. */
class IndexIncomingLettersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('governorate_letters.view') === true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'status' => ['nullable', Rule::enum(LetterStatus::class)],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('governorate_letters.attributes');
    }

    public function filters(): IncomingLetterFilters
    {
        return IncomingLetterFilters::fromInput($this->validated());
    }
}
