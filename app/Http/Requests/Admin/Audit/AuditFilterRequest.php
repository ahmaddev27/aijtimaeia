<?php

namespace App\Http\Requests\Admin\Audit;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Services\Audit\AuditFilters;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The filters shared by the audit screen and its export; access is the route's `audit.view` permission. */
class AuditFilterRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'log_name' => ['nullable', Rule::enum(AuditLogName::class)],
            'event' => ['nullable', Rule::enum(AuditEvent::class)],
            'causer_id' => ['nullable', 'integer', 'min:1'],
            'subject_type' => ['nullable', Rule::enum(AuditSubjectType::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return __('audit.attributes');
    }

    public function filters(): AuditFilters
    {
        return AuditFilters::fromInput($this->validated());
    }
}
