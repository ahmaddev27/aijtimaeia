<?php

namespace App\Http\Requests\Admin\Intake;

use App\Enums\IntakeTicketDisplayStatus;
use App\Services\Intake\IntakeTicketFilters;
use App\Services\Intake\TicketCodeCodec;
use App\Support\IntakePeriod;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexIntakeTicketsRequest extends FormRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'period' => ['nullable', 'date_format:Y-m'],
            'governorate_id' => ['nullable', 'integer', 'exists:governorates,id'],
            'status' => ['nullable', Rule::enum(IntakeTicketDisplayStatus::class)],
            'code' => ['nullable', $this->codeRule(...)],
            'batch_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** The same rule as the public check: 8 digits up to the configured length, so an issued 8-digit ticket is still found. */
    private function codeRule(string $attribute, mixed $value, Closure $fail): void
    {
        $codec = app(TicketCodeCodec::class);

        if (! is_string($value) || ! $codec->isWellFormed($value)) {
            $fail('validation.digits_between')->translate(['min' => TicketCodeCodec::MIN_DIGITS, 'max' => $codec->digits()]);
        }
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('intake.attributes');
    }

    public function filters(): IntakeTicketFilters
    {
        $period = filled($this->validated('period')) ? IntakePeriod::fromMonth((string) $this->validated('period')) : IntakePeriod::current();

        return new IntakeTicketFilters(
            $period,
            filled($this->validated('governorate_id')) ? (int) $this->validated('governorate_id') : null,
            IntakeTicketDisplayStatus::tryFrom((string) $this->validated('status')),
            filled($this->validated('code')) ? (string) $this->validated('code') : null,
            filled($this->validated('batch_id')) ? (int) $this->validated('batch_id') : null,
        );
    }
}
