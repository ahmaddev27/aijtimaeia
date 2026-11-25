<?php

namespace App\Services\Reports;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Services\Lookups\LookupMapCache;

/** The choices of the filter forms of the case-study and disbursement reports. */
class CaseStudyReportOptions
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /** @return array<string, list<array{value: string|int, label: string}>> */
    public function all(bool $withStatus): array
    {
        $options = [
            'governorates' => collect($this->lookups->governorates())
                ->map(fn (string $name, int $id): array => ['value' => $id, 'label' => $name])->values()->all(),
            'currencies' => array_map(fn (Currency $c): array => ['value' => $c->value, 'label' => $c->label()], Currency::cases()),
        ];

        return $withStatus
            ? $options + ['statuses' => array_map(fn (CaseStudyStatus $s): array => ['value' => $s->value, 'label' => $s->label()], CaseStudyStatus::cases())]
            : $options;
    }
}
