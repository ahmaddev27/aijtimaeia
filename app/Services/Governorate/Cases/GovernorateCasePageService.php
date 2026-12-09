<?php

namespace App\Services\Governorate\Cases;

use App\Enums\Contracts\HasArabicLabel;
use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Services\Import\CaseStudies\CaseImportColumns;

/** The lists the add-case form offers, as value and Arabic label pairs. */
class GovernorateCasePageService
{
    /** @return array{genders: list<array{value: string, label: string}>, marital_statuses: list<array{value: string, label: string}>, housing_types: list<array{value: string, label: string}>, currencies: list<array{value: string, label: string}>} */
    public function formOptions(): array
    {
        return [
            'genders' => $this->options(Gender::cases()),
            'marital_statuses' => $this->options(MaritalStatus::cases()),
            'housing_types' => $this->options(HousingType::cases()),
            'currencies' => $this->options(Currency::cases()),
        ];
    }

    /** @return array{max_rows: int} what the import page tells about the file limits */
    public function importLimits(): array
    {
        return ['max_rows' => CaseImportColumns::MAX_ROWS];
    }

    /**
     * @param  list<Gender|MaritalStatus|HousingType|Currency>  $cases
     * @return list<array{value: string, label: string}>
     */
    private function options(array $cases): array
    {
        return array_map(fn (HasArabicLabel&\BackedEnum $case): array => ['value' => (string) $case->value, 'label' => $case->label()], $cases);
    }
}
