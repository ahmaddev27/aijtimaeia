<?php

namespace App\Services\Reports;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Services\Lookups\LookupMapCache;

/** The choices of the report filters, from the cached lookup maps and the enums. */
class PersonReportOptions
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function all(): array
    {
        return [
            'governorates' => $this->pairs($this->lookups->governorates()),
            'sectors' => $this->sectors(),
            'committees' => $this->pairs($this->lookups->committees()),
            'lists' => [
                ['value' => PersonReportFilters::LIST_LEADERSHIP, 'label' => __('reports_persons.lists.leadership')],
                ['value' => PersonReportFilters::LIST_ALLOWANCE, 'label' => __('reports_persons.lists.allowance')],
            ],
            'types' => array_map(fn (DataReviewType $type): array => ['value' => $type->value, 'label' => $type->label()], DataReviewType::cases()),
            'statuses' => array_map(fn (DataReviewStatus $status): array => ['value' => $status->value, 'label' => $status->label()], DataReviewStatus::cases()),
        ];
    }

    /**
     * @param  array<int, string>  $names
     * @return list<array<string, mixed>>
     */
    private function pairs(array $names): array
    {
        $options = [];

        foreach ($names as $id => $name) {
            $options[] = ['value' => (string) $id, 'label' => $name];
        }

        return $options;
    }

    /** @return list<array<string, mixed>> */
    private function sectors(): array
    {
        $options = [];

        foreach ($this->lookups->sectors() as $id => [$name, $governorateId]) {
            $options[] = ['value' => (string) $id, 'label' => $name, 'governorate_id' => $governorateId];
        }

        return $options;
    }
}
