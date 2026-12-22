<?php

namespace App\Http\Requests\ExternalCases;

use App\Enums\ExternalCaseStatus;
use App\Enums\ListDateBasis;
use App\Models\ExternalCase;
use App\Services\ExternalCases\ExternalCaseListFilters;
use App\Services\ExternalCases\ExternalCaseListService;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The filters and page of the external-cases list. The governorate scope is the repository's, not this request's. */
class ExternalCaseIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', ExternalCase::class) ?? false;
    }

    /** Hindi digits are accepted where a number or a date is typed, and «15/2026» fills number and year at once. */
    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['outgoing_number', 'date_from', 'date_to', 'page', 'per_page'] as $key) {
            if (is_string($this->input($key))) {
                $clean[$key] = NumericText::sanitize($this->input($key));
            }
        }

        $matched = preg_match('#^(\d+)/(\d+)$#', $clean['outgoing_number'] ?? '', $match) === 1;
        $this->merge([...$clean, ...($matched ? ['outgoing_number' => $match[1], 'outgoing_year' => $match[2]] : [])]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ExternalCaseStatus::class)],
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'date_basis' => ['nullable', Rule::in(array_column(ListDateBasis::forExternalCases(), 'value'))],
            'outgoing_number' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'outgoing_year' => ['nullable', 'integer', 'between:2000,2100'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', Rule::in(ExternalCaseListService::PER_PAGE_OPTIONS)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('external_cases.attributes');
    }

    /** Whether the user may delete a disbursed case: ExternalCasePolicy::deleteDisbursed, which the list's icons read. */
    public function canDeleteDisbursed(): bool
    {
        return (bool) $this->user()?->can('deleteDisbursed', ExternalCase::class);
    }

    public function canCreate(): bool
    {
        return (bool) $this->user()?->can('create', ExternalCase::class);
    }

    public function canExport(): bool
    {
        return (bool) $this->user()?->can('export', ExternalCase::class);
    }

    public function filters(): ExternalCaseListFilters
    {
        return ExternalCaseListFilters::fromInput($this->validated());
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? ExternalCaseListService::DEFAULT_PER_PAGE);
    }
}
