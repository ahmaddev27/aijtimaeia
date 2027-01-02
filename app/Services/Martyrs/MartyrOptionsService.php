<?php

namespace App\Services\Martyrs;

use App\Enums\Contracts\HasArabicLabel;
use App\Enums\Gender;
use App\Enums\HealthStatus;
use App\Enums\HousingStatus;
use App\Enums\InfoSource;
use App\Enums\LookupType;
use App\Enums\MaritalStatus;
use App\Enums\MartyrRank;
use App\Enums\SalaryCurrency;
use App\Repositories\Contracts\LookupRepository;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/** The choices of the martyr forms, the same for the public form and the staff forms. */
class MartyrOptionsService
{
    public function __construct(private readonly LookupRepository $lookups) {}

    /** @return array<string, list<array{value: string, label: string}>> */
    public function options(): array
    {
        return [
            'genders' => $this->pairs(Gender::cases()),
            'marital_statuses' => $this->pairs(MaritalStatus::cases()),
            'currencies' => $this->pairs(SalaryCurrency::cases()),
            'governorates' => $this->governorates(),
            'ranks' => $this->pairs(MartyrRank::cases()),
            'health_statuses' => $this->pairs(HealthStatus::cases()),
            'housing_statuses' => $this->pairs(HousingStatus::cases()),
            'info_sources' => $this->pairs(InfoSource::cases()),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private function governorates(): array
    {
        return $this->lookups->options(LookupType::Governorate)
            ->filter(fn (Model $governorate): bool => (bool) $governorate->getAttribute('is_active'))
            ->map(fn (Model $governorate): array => ['value' => (string) $governorate->getKey(), 'label' => (string) $governorate->getAttribute('name')])
            ->values()
            ->all();
    }

    /**
     * @param  list<BackedEnum&HasArabicLabel>  $cases
     * @return list<array{value: string, label: string}>
     */
    private function pairs(array $cases): array
    {
        return array_map(fn (BackedEnum&HasArabicLabel $case): array => ['value' => (string) $case->value, 'label' => $case->label()], $cases);
    }
}
