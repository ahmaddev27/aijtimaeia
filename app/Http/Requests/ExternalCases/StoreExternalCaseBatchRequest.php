<?php

namespace App\Http\Requests\ExternalCases;

use App\Http\Requests\ExternalCases\Concerns\ChoosesBatchGovernorate;
use App\Models\ExternalCaseBatch;
use App\Services\ExternalCases\ExternalCaseBatchService;
use Illuminate\Foundation\Http\FormRequest;

/** The chosen request ids of a new batch. Which of them are really available is decided by the service, under a lock. */
class StoreExternalCaseBatchRequest extends FormRequest
{
    use ChoosesBatchGovernorate;

    public function authorize(): bool
    {
        return $this->user()?->can('create', ExternalCaseBatch::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'governorate_id' => $this->governorateRules($this->user()?->governorate_id === null),
            'case_ids' => ['required', 'array', 'min:1', 'max:'.ExternalCaseBatchService::MAX_CASES],
            'case_ids.*' => ['integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...$this->governorateMessages(),
            'case_ids.required' => __('external_cases.batch.none_selected'),
            'case_ids.min' => __('external_cases.batch.none_selected'),
            'case_ids.max' => __('external_cases.batch.too_many', ['max' => ExternalCaseBatchService::MAX_CASES]),
            'case_ids.*.integer' => __('external_cases.batch.invalid_ids'),
            'case_ids.*.min' => __('external_cases.batch.invalid_ids'),
        ];
    }

    /** @return list<int> */
    public function caseIds(): array
    {
        return array_values(array_map('intval', (array) $this->validated('case_ids')));
    }
}
