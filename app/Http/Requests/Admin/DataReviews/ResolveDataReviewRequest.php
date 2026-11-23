<?php

namespace App\Http\Requests\Admin\DataReviews;

use App\Enums\DataReviewResolution;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveDataReviewRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'resolution' => ['required', Rule::enum(DataReviewResolution::class)],
            'value' => ['nullable', 'required_if:resolution,'.DataReviewResolution::ManualEdit->value, 'string', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return trans('data_reviews.attributes');
    }

    public function resolution(): DataReviewResolution
    {
        return DataReviewResolution::from($this->validated('resolution'));
    }
}
