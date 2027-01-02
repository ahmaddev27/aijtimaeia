<?php

namespace App\Services\Martyrs;

use App\Enums\Gender;
use App\Enums\HealthStatus;
use App\Enums\HousingStatus;
use App\Enums\InfoSource;
use App\Enums\MaritalStatus;
use App\Enums\MartyrRank;
use App\Enums\SalaryCurrency;
use App\Services\Lookups\LookupMapCache;

/** How the values of a martyr form read in Arabic, for the staff pages and the export alike. */
class MartyrValuePresenter
{
    private const ENUMS = [
        'gender' => Gender::class,
        'marital_status' => MaritalStatus::class,
        'salary_currency' => SalaryCurrency::class,
        'rank' => MartyrRank::class,
        'health_status' => HealthStatus::class,
        'housing_status' => HousingStatus::class,
        'info_source' => InfoSource::class,
    ];

    private const GOVERNORATE_FIELDS = ['governorate_id', 'before_governorate_id', 'family_governorate_id'];

    public function __construct(private readonly LookupMapCache $lookups) {}

    /** @param  mixed  $value  a value of MartyrFormData */
    public function value(string $field, mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => (string) __($value ? 'martyrs_admin.yes' : 'martyrs_admin.no'),
            in_array($field, self::GOVERNORATE_FIELDS, true) => $this->governorate((int) $value),
            isset(self::ENUMS[$field]) => self::ENUMS[$field]::tryFrom((string) $value)?->label(),
            default => (string) $value,
        };
    }

    public function governorate(?int $id): ?string
    {
        return $id === null ? null : ($this->lookups->governorates()[$id] ?? null);
    }

    /**
     * @param  list<array<string, mixed>>  $rows  spouses or children of MartyrFormData
     * @return list<array<string, string|null>> the same rows with every value as it reads
     */
    public function relatives(array $rows): array
    {
        return array_map(
            fn (array $row): array => array_combine(
                array_keys($row),
                array_map($this->value(...), array_keys($row), array_values($row)),
            ),
            $rows,
        );
    }
}
