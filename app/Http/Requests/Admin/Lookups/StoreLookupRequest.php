<?php

namespace App\Http\Requests\Admin\Lookups;

use App\Enums\LookupType;
use App\Services\Lookups\LookupService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLookupRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $type = $this->lookupType();
        $parent = $type->parent();

        return [
            'name' => ['required', 'string', 'min:2', 'max:'.$type->maxLength(), $this->uniqueName()],
            'is_active' => ['sometimes', 'boolean'],
            'parent_id' => $parent === null
                ? ['prohibited']
                : ['required', 'integer', Rule::exists($parent->table(), 'id')],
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
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['parent_id.prohibited' => __('lookups.messages.parent_prohibited')];
    }

    public function lookupType(): LookupType
    {
        $type = $this->route('type');

        return $type instanceof LookupType ? $type : LookupType::from((string) $type);
    }

    protected function exceptId(): ?int
    {
        return null;
    }

    protected function parentIdForUniqueness(): ?int
    {
        return $this->filled('parent_id') ? (int) $this->input('parent_id') : null;
    }

    private function uniqueName(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (app(LookupService::class)->nameTaken($this->lookupType(), (string) $value, $this->parentIdForUniqueness(), $this->exceptId())) {
                $fail(__('lookups.messages.name_unique', ['type' => $this->lookupType()->singularLabel()]));
            }
        };
    }
}
