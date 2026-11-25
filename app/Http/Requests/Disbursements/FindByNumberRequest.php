<?php

namespace App\Http\Requests\Disbursements;

use Illuminate\Foundation\Http\FormRequest;

class FindByNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route permission middleware decides
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['number' => ['nullable', 'string', 'max:30']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['number' => __('disbursements.attributes.number')];
    }
}
