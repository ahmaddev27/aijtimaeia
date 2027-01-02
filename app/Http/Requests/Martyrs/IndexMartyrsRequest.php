<?php

namespace App\Http\Requests\Martyrs;

use App\Enums\MartyrLinkStatus;
use App\Services\Martyrs\MartyrFilters;
use App\Services\Martyrs\MartyrPageService;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The filters and page of the martyr list; the permission is the route's. */
class IndexMartyrsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['governorate_id', 'page', 'per_page'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => NumericText::sanitize($this->input($key))]);
            }
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'link_status' => ['nullable', Rule::enum(MartyrLinkStatus::class)],
            'bad_id' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', Rule::in(MartyrPageService::PER_PAGE_OPTIONS)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('martyrs_admin.filters');
    }

    public function filters(): MartyrFilters
    {
        return MartyrFilters::fromInput($this->validated());
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? MartyrPageService::DEFAULT_PER_PAGE);
    }
}
