<?php

namespace App\Http\Requests\Admin\DataReviews;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Services\DataReview\DataReviewFilters;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexDataReviewsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(DataReviewStatus::class)],
            'type' => ['nullable', Rule::enum(DataReviewType::class)],
            'field' => ['nullable', 'string', Rule::in(array_keys(trans('data_reviews.fields')))],
            'person' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.DataReviewFilters::MAX_PER_PAGE],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return trans('data_reviews.attributes');
    }

    public function filters(): DataReviewFilters
    {
        $data = $this->safe();

        return new DataReviewFilters(
            DataReviewStatus::tryFrom((string) $data->input('status')) ?? DataReviewStatus::Open,
            DataReviewType::tryFrom((string) $data->input('type')),
            $data->input('field') ?: null,
            (int) ($data->input('per_page') ?: DataReviewFilters::DEFAULT_PER_PAGE),
            $data->input('person') ? (int) $data->input('person') : null,
        );
    }
}
