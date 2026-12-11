<?php

namespace App\Http\Requests\ExternalCases;

use App\Http\Requests\ExternalCases\Concerns\ChoosesBatchGovernorate;
use App\Services\ExternalCases\ExternalCaseBatchPageService;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The «إنشاء كشف» screen: one page of the approved requests that are in no batch. */
class ExternalCaseBatchCandidatesRequest extends FormRequest
{
    use ChoosesBatchGovernorate;

    /** A refused choice lands on the create page itself, which shows the error, never on the list (#335). */
    protected $redirectRoute = 'external-case-batches.create';

    /**
     * The route's `external_cases.batch` permission is the gate. A user with no governorate sees an empty list:
     * the page offers nothing and the store route refuses them (ExternalCaseBatchPolicy::create).
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['page', 'per_page', 'governorate_id'] as $key) {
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
            'governorate_id' => $this->governorateRules(false),
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', Rule::in(ExternalCaseBatchPageService::PER_PAGE_OPTIONS)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->governorateMessages();
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? ExternalCaseBatchPageService::DEFAULT_PER_PAGE);
    }
}
