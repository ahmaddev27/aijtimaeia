<?php

namespace App\Http\Requests\Persons;

use App\Enums\Permission;
use App\Models\Committee;
use App\Services\Import\RoleBuilder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An organisational role added by hand: the title and, optionally, an active committee. */
class StorePersonRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PersonsUpdate->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:'.RoleBuilder::TITLE_LIMIT],
            'committee_id' => ['nullable', 'integer', Rule::exists(Committee::class, 'id')->where('is_active', true)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'title' => (string) __('persons.attributes.role_title'),
            'committee_id' => (string) __('persons.attributes.committee_id'),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.max' => __('persons.roles.title_too_long'),
            'committee_id.exists' => __('persons.roles.committee_missing'),
        ];
    }

    public function title(): string
    {
        return (string) $this->validated('title');
    }

    public function committeeId(): ?int
    {
        $id = $this->validated('committee_id');

        return $id === null || $id === '' ? null : (int) $id;
    }
}
