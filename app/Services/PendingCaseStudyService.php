<?php

namespace App\Services;

use App\Enums\Currency;
use App\Repositories\Contracts\PendingCaseStudyRepository;
use App\Services\CaseStudies\PendingQueueFilters;
use App\Services\CaseStudies\PendingRowPresenter;
use App\Services\Lookups\LookupMapCache;

/** The «قيد الانتظار» work list (FR-APR-06): read only, oldest study first. */
class PendingCaseStudyService
{
    public function __construct(
        private readonly PendingCaseStudyRepository $queue,
        private readonly PendingRowPresenter $rows,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * @return array{data: list<array<string, mixed>>, total: int, current_page: int, per_page: int, last_page: int}
     */
    public function page(PendingQueueFilters $filters, int $page, int $perPage): array
    {
        $perPage = max(1, min($perPage, PendingQueueFilters::MAX_PER_PAGE));
        $total = $this->queue->count($filters);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $lastPage));

        $ids = $total === 0 ? [] : $this->queue->pageIds($filters, ($page - 1) * $perPage, $perPage);
        $data = $this->queue->findInOrder($ids)->map(fn ($study): array => $this->rows->present($study))->values()->all();

        return ['data' => $data, 'total' => $total, 'current_page' => $page, 'per_page' => $perPage, 'last_page' => $lastPage];
    }

    /** @return array{governorates: list<array{value: string, label: string}>, currencies: list<array{value: string, label: string}>, creators: list<array{value: string, label: string}>} */
    public function options(): array
    {
        return [
            'governorates' => array_map(
                fn (int $id, string $name): array => ['value' => (string) $id, 'label' => $name],
                array_keys($this->lookups->governorates()),
                array_values($this->lookups->governorates()),
            ),
            'currencies' => array_map(fn (Currency $c): array => ['value' => $c->value, 'label' => $c->label()], Currency::cases()),
            'creators' => array_map(
                fn (array $user): array => ['value' => (string) $user['id'], 'label' => $user['name']],
                $this->queue->creatorOptions(),
            ),
        ];
    }
}
