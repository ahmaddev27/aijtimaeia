<?php

namespace App\Http\Requests\Admin\Lookups;

use App\Enums\LookupType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLookupAliasRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->input('scope_id') === null && $this->merge(['scope_id' => 0]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(LookupType::values())],
            'scope_id' => ['required', 'integer', 'min:0'],
            'alias' => ['required', 'string', 'min:1', 'max:190'],
            'target_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('lookups.attributes');
    }

    /**
     * @return array{type: string, scope_id: int, alias: string, target_id: int}
     */
    public function aliasData(): array
    {
        $data = $this->validated();

        return [
            'type' => (string) $data['type'],
            'scope_id' => (int) $data['scope_id'],
            'alias' => (string) $data['alias'],
            'target_id' => (int) $data['target_id'],
        ];
    }
}
