<?php

namespace App\Http\Requests\ExternalCases;

use App\Models\ExternalCaseBatch;
use App\Services\ExternalCases\ExternalCaseBatchPageService;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The «إنشاء كشف» screen: one page of the approved requests that are in no batch. */
class ExternalCaseBatchCandidatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ExternalCaseBatch::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['page', 'per_page'] as $key) {
            if (is_string($this->input($key))) {
                $clean[$key] = NumericText::sanitize($this->input($key));
            }
        }

        $this->merge($clean);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', Rule::in(ExternalCaseBatchPageService::PER_PAGE_OPTIONS)],
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? ExternalCaseBatchPageService::DEFAULT_PER_PAGE);
    }
}
