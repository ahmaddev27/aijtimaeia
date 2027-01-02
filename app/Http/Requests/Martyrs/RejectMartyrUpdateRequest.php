<?php

namespace App\Http\Requests\Martyrs;

use Illuminate\Foundation\Http\FormRequest;

/** The note of a rejection is required: it is what the next staff member reads. */
class RejectMartyrUpdateRequest extends FormRequest
{
    private const MAX_NOTE = 500;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['note' => ['required', 'string', 'min:3', 'max:'.self::MAX_NOTE]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('martyrs_admin.attributes');
    }

    public function note(): string
    {
        return (string) $this->validated('note');
    }
}
