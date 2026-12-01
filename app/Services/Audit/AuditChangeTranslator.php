<?php

namespace App\Services\Audit;

use App\Enums\AuditSubjectType;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\DataReviewResolution;
use App\Enums\DataReviewStatus;
use App\Enums\HousingType;
use App\Enums\ImportRunStatus;
use App\Enums\LookupType;
use Illuminate\Support\Facades\Lang;

/**
 * Arabic field labels and value labels for the audited objects that are not persons (lookups, roles, settings,
 * users, case studies, ...). A person's change goes through PersonChangeTranslator; this class falls back to it for
 * the fields both share (lookup parents, dates), so no label is written twice.
 */
class AuditChangeTranslator
{
    private const BOOLEAN_FIELDS = ['is_active', 'exempt'];

    public function __construct(private readonly PersonChangeTranslator $person) {}

    public function label(string $field): string
    {
        $key = 'audit.fields.'.str_replace('.', '_', $field);

        return Lang::has($key) ? (string) trans($key) : $this->person->label($field);
    }

    public function value(string $field, mixed $value, ?AuditSubjectType $subject = null): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match (true) {
            is_bool($value), in_array($field, self::BOOLEAN_FIELDS, true) => __(filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'audit.yes' : 'audit.no'),
            default => $this->named($field, $value, $subject) ?? $this->person->value($field, $value),
        };
    }

    private function named(string $field, mixed $value, ?AuditSubjectType $subject): ?string
    {
        $raw = (string) (is_scalar($value) ? $value : '');

        return match ($field) {
            'type' => LookupType::tryFrom($raw)?->singularLabel(),
            'status' => $this->status($raw, $subject),
            'resolution' => DataReviewResolution::tryFrom($raw)?->label(),
            'housing_type' => HousingType::tryFrom($raw)?->label(),
            'rent_currency' => Currency::tryFrom($raw)?->label(),
            default => null,
        };
    }

    private function status(string $value, ?AuditSubjectType $subject): ?string
    {
        return match ($subject) {
            AuditSubjectType::DataReview => DataReviewStatus::tryFrom($value)?->label(),
            AuditSubjectType::ImportRun => ImportRunStatus::tryFrom($value)?->label(),
            default => CaseStudyStatus::tryFrom($value)?->label(),
        };
    }
}
