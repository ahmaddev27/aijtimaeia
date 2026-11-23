<?php

namespace App\Http\Requests\Admin\Lookups;

use App\Enums\LookupType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The query string of both lookup screens: which table, and an optional name search. */
class LookupIndexRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'string', Rule::in(LookupType::values())],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function lookupType(): LookupType
    {
        return LookupType::from((string) $this->validated('type', LookupType::Governorate->value));
    }

    public function searchTerm(): ?string
    {
        $term = trim((string) $this->validated('search', ''));

        return $term === '' ? null : $term;
    }
}
