<?php

namespace App\Http\Requests\Admin\Intake;

class GenerateIntakeTicketsRequest extends IntakeScopeRequest
{
    /** One request makes at most this many, so a single response and a single transaction stay small. */
    public const MAX_PER_REQUEST = 500;

    public function rules(): array
    {
        return parent::rules() + ['count' => ['required', 'integer', 'min:1', 'max:'.self::MAX_PER_REQUEST]];
    }

    public function count(): int
    {
        return (int) $this->validated('count');
    }
}
