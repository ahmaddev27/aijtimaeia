<?php

namespace App\Services\Audit;

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Enums\PersonSource;
use App\Enums\RoleSource;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Support\Facades\Lang;

/**
 * The one place that turns a stored person change into Arabic: attribute labels, enum labels, yes/no, dd-mm-yyyy
 * dates and lookup names. The person history tab and the admin audit screen both use it; lookup names come from the
 * cached maps, so a page of changes costs no query.
 */
class PersonChangeTranslator
{
    private const BOOLEAN_FIELDS = ['is_verified', 'is_leadership', 'in_allowance_list'];

    private const DATE_FIELDS = ['birth_date'];

    public function __construct(private readonly LookupMapCache $lookups) {}

    public function label(string $field): string
    {
        $key = "persons.attributes.$field";

        return Lang::has($key) ? (string) trans($key) : $field;
    }

    public function value(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match (true) {
            in_array($field, self::BOOLEAN_FIELDS, true) => __($this->truthy($value) ? 'audit.yes' : 'audit.no'),
            in_array($field, self::DATE_FIELDS, true) => $this->date((string) $value),
            default => $this->named($field, $value) ?? $this->plain($value),
        };
    }

    private function truthy(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function date(string $value): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $parts) === 1
            ? "{$parts[3]}-{$parts[2]}-{$parts[1]}"
            : $value;
    }

    private function named(string $field, mixed $value): ?string
    {
        $id = (int) $value;

        return match ($field) {
            'gender' => Gender::tryFrom((string) $value)?->label(),
            'marital_status' => MaritalStatus::tryFrom((string) $value)?->label(),
            'id_status' => IdStatus::tryFrom((string) $value)?->label(),
            'source' => PersonSource::tryFrom((string) $value)?->label(),
            'role_source' => RoleSource::tryFrom((string) $value)?->label(),
            'role_committee_id' => $this->lookups->committees()[$id] ?? null,
            'role_org_task_id' => $this->lookups->orgTasks()[$id] ?? null,
            'governorate_id', 'budget_governorate_id' => $this->lookups->governorates()[$id] ?? null,
            'sector_id' => $this->lookups->sectors()[$id][0] ?? null,
            'region_id' => $this->lookups->regions()[$id][0] ?? null,
            'org_task_id' => $this->lookups->orgTasks()[$id] ?? null,
            default => null,
        };
    }

    private function plain(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE);
    }
}
