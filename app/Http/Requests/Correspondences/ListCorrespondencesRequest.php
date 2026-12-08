<?php

namespace App\Http\Requests\Correspondences;

use App\Enums\Permission;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;

class ListCorrespondencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesView->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('page'))) {
            $this->merge(['page' => NumericText::sanitize($this->input('page'))]);
        }
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['page' => ['nullable', 'integer', 'min:1', 'max:10000']];
    }

    public function canCreate(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesCreate->value) ?? false;
    }
}
