<?php

namespace App\Http\Requests\Admin\Intake;

use App\Support\IntakePeriod;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** A governorate and a month (`YYYY-MM`): the scope of a quota, a generation or a bulk revoke. */
abstract class IntakeScopeRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'governorate_id' => ['required', 'integer', 'exists:governorates,id'],
            'period' => ['required', 'date_format:Y-m'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('intake.attributes');
    }

    public function governorateId(): int
    {
        return (int) $this->validated('governorate_id');
    }

    public function period(): CarbonImmutable
    {
        return IntakePeriod::fromMonth((string) $this->validated('period'));
    }
}
