<?php

namespace App\Http\Requests\ExternalCases;

use App\Models\ExternalCaseBatch;
use App\Services\ExternalCases\ExternalCaseBatchFilters;
use App\Services\ExternalCases\ExternalCaseBatchPageService;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The filters and page of the batches list. The governorate scope is the repository's, not this request's. */
class ExternalCaseBatchIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', ExternalCaseBatch::class) ?? false;
    }

    /** Hindi digits are accepted where a number is typed, and «15/2026» fills number and year at once. */
    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['batch_number', 'batch_year', 'page', 'per_page'] as $key) {
            if (is_string($this->input($key))) {
                $clean[$key] = NumericText::sanitize($this->input($key));
            }
        }

        $matched = preg_match('#^(\d+)/(\d+)$#', $clean['batch_number'] ?? '', $match) === 1;
        $this->merge([...$clean, ...($matched ? ['batch_number' => $match[1], 'batch_year' => $match[2]] : [])]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'batch_number' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'batch_year' => ['nullable', 'integer', 'between:2000,2100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', Rule::in(ExternalCaseBatchPageService::PER_PAGE_OPTIONS)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('external_cases.attributes');
    }

    public function canCreate(): bool
    {
        return (bool) $this->user()?->can('create', ExternalCaseBatch::class);
    }

    public function filters(): ExternalCaseBatchFilters
    {
        return ExternalCaseBatchFilters::fromInput($this->validated());
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? ExternalCaseBatchPageService::DEFAULT_PER_PAGE);
    }
}
