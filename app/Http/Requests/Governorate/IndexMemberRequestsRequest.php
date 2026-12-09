<?php

namespace App\Http\Requests\Governorate;

use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Services\Governorate\MemberRequestFilters;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The portal list: the permission and the governorate boundary are the route's and the service's, not this request's. */
class IndexMemberRequestsRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(MemberRequestStatus::class)],
            'source' => ['nullable', Rule::enum(MemberRequestSource::class)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('governorate_portal.attributes');
    }

    public function filters(): MemberRequestFilters
    {
        return MemberRequestFilters::fromInput($this->validated());
    }
}
