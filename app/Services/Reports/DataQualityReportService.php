<?php

namespace App\Services\Reports;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\IdStatus;
use App\Repositories\Contracts\PersonReportRepository;

/**
 * FR-RPT-07: people per ID status, review items per type and status, and the values not linked to the hierarchy.
 * The unlinked counts have no link: the search page cannot filter on «no value».
 */
class DataQualityReportService
{
    public function __construct(
        private readonly PersonReportRepository $people,
        private readonly ReportCache $cache,
        private readonly PersonReportLinks $links,
    ) {}

    /**
     * @return array{id_statuses: list<array<string, mixed>>, reviews: list<array<string, mixed>>, unlinked: list<array<string, mixed>>, reviews_note: string}
     */
    public function report(PersonReportFilters $filters): array
    {
        /** @var array{id_statuses: array<string, int>, reviews: list<array{type: string, status: string, total: int}>, unlinked: array<string, int>} $counts */
        $counts = $this->cache->remember('persons-quality', $filters->toArray(), fn (): array => [
            'id_statuses' => $this->people->idStatusCounts($filters->governorateId),
            'reviews' => $this->people->reviewCounts($filters->governorateId, $filters->reviewType, $filters->reviewStatus),
            'unlinked' => $this->people->unlinkedCounts($filters->governorateId),
        ]);

        return [
            'id_statuses' => $this->idStatuses($counts['id_statuses'], $filters),
            'reviews' => $this->reviews($counts['reviews'], $filters),
            'unlinked' => $this->unlinked($counts['unlinked']),
            'reviews_note' => __('reports_persons.reviews_note'),
        ];
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array<string, mixed>>
     */
    private function idStatuses(array $counts, PersonReportFilters $filters): array
    {
        return array_map(fn (IdStatus $status): array => [
            'value' => $status->value,
            'name' => $status->label(),
            'total' => $counts[$status->value] ?? 0,
            'href' => $this->links->personsByIdStatus($status, $filters),
        ], IdStatus::cases());
    }

    /**
     * @param  list<array{type: string, status: string, total: int}>  $rows
     * @return list<array<string, mixed>>
     */
    private function reviews(array $rows, PersonReportFilters $filters): array
    {
        $byTypeStatus = [];

        foreach ($rows as $row) {
            $byTypeStatus[$row['type']][$row['status']] = $row['total'];
        }

        $types = $filters->reviewType ? [$filters->reviewType] : DataReviewType::cases();
        $statuses = $filters->reviewStatus ? [$filters->reviewStatus] : DataReviewStatus::cases();

        return array_map(fn (DataReviewType $type): array => [
            'value' => $type->value,
            'name' => $type->label(),
            'total' => array_sum($byTypeStatus[$type->value] ?? []),
            'statuses' => array_map(fn (DataReviewStatus $status): array => [
                'value' => $status->value,
                'name' => $status->label(),
                'total' => $byTypeStatus[$type->value][$status->value] ?? 0,
                'href' => $this->links->reviews($type->value, $status->value, $filters),
            ], $statuses),
        ], $types);
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array<string, mixed>>
     */
    private function unlinked(array $counts): array
    {
        return array_map(fn (string $key, int $total): array => [
            'value' => $key,
            'name' => __("reports_persons.unlinked.{$key}"),
            'total' => $total,
            'href' => null,
        ], array_keys($counts), $counts);
    }
}
