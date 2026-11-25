<?php

namespace App\Http\Requests\Disbursements;

use App\Services\CaseStudies\PendingQueueFilters;
use Illuminate\Foundation\Http\FormRequest;

class PendingListRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...PendingQueueFilters::rules(),
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.PendingQueueFilters::MAX_PER_PAGE],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('pending_list.attributes');
    }

    public function filters(): PendingQueueFilters
    {
        return PendingQueueFilters::fromInput($this->validated());
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?: 1);
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?: PendingQueueFilters::DEFAULT_PER_PAGE);
    }
}
