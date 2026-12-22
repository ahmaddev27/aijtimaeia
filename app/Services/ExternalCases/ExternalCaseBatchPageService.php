<?php

namespace App\Services\ExternalCases;

use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseBatchRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Repositories\Contracts\ExternalPersonRepository;
use App\Services\Lookups\LookupMapCache;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * What the batch screens show: the list of batches, one batch with its requests, and the requests a new batch may
 * take. Names come from the cached governorate map and the frozen snapshots, never a query per row.
 */
class ExternalCaseBatchPageService
{
    public const PER_PAGE_OPTIONS = [25, 50, 100, 200];

    public const DEFAULT_PER_PAGE = 50;

    public function __construct(
        private readonly ExternalCaseBatchRepository $batches,
        private readonly ExternalCaseRepository $cases,
        private readonly ExternalPersonRepository $persons,
        private readonly ExternalCaseBatchSummary $summary,
        private readonly ExternalCasePresenter $presenter,
        private readonly LookupMapCache $lookups,
        private readonly ExternalCaseBatchGovernorateRules $governorates,
    ) {}

    /** @return array<string, mixed> a page of the batches the user may reach */
    public function list(ExternalCaseBatchFilters $filters, User $user, int $perPage): array
    {
        $page = $this->batches->paginate($filters, $user, min($perPage, max(self::PER_PAGE_OPTIONS)));
        $rows = new EloquentCollection($page->items());
        $rows->load('creator:id,name');
        $summary = $this->summary->forBatches($rows->map(fn (ExternalCaseBatch $b): int => $b->id)->all());

        return [
            ...$this->paging($page),
            'data' => $rows->map(fn (ExternalCaseBatch $batch): array => [
                ...$this->header($batch),
                'cases_count' => $summary[$batch->id]['cases'],
                'totals' => $summary[$batch->id]['totals'],
            ])->values()->all(),
        ];
    }

    /** @return array{governorates: list<array{id: int, name: string}>} */
    public function options(User $user): array
    {
        return [
            'governorates' => $this->batchGovernorates($user),
        ];
    }

    /** @return array{batch: array<string, mixed>, cases: list<array<string, mixed>>} */
    public function show(ExternalCaseBatch $batch): array
    {
        $batch->load('creator:id,name');
        $summary = $this->summary->forBatches([$batch->id])[$batch->id];

        return [
            'batch' => [...$this->header($batch), 'cases_count' => $summary['cases'], 'totals' => $summary['totals']],
            'cases' => $this->cases->ofBatch($batch->id)->values()
                ->map(fn (ExternalCase $case, int $index): array => $this->batchRow($case, $index + 1))->all(),
        ];
    }

    /**
     * The governorates a user may choose for a new batch; empty for a user locked to their own.
     *
     * @return list<array{id: int, name: string}>
     */
    public function batchGovernorates(User $user): array
    {
        return $this->governorates->canChoose($user)
            ? collect($this->lookups->governorates())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all()
            : [];
    }

    /** @return array<string, mixed> one page of the governorate's approved requests that are in no batch */
    public function candidates(User $user, ?int $requestedGovernorate, int $perPage): array
    {
        $governorateId = $this->governorates->resolve($user, $requestedGovernorate);
        if ($governorateId === null) {
            return ['data' => [], 'page' => 1, 'last_page' => 1, 'per_page' => $perPage, 'total' => 0, 'from' => null, 'to' => null, 'governorate_id' => null];
        }

        $page = $this->cases->approvedUnbatched($governorateId, min($perPage, max(self::PER_PAGE_OPTIONS)));
        $names = $this->persons->namesByIds(array_values(array_unique(collect($page->items())->map(fn (ExternalCase $c): int => $c->external_person_id)->all())));

        return [
            ...$this->paging($page),
            'governorate_id' => $governorateId,
            'data' => collect($page->items())->map(fn (ExternalCase $case): array => [
                'id' => $case->id,
                'number' => $this->presenter->number($case),
                'person_name' => $names[$case->external_person_id] ?? null,
                'family_size' => $case->family_size,
                'amount_text' => Money::format($case->amount, $case->currency),
                'letter_date' => $this->presenter->date($case->letter_date),
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function header(ExternalCaseBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'number' => $batch->batch_number.'/'.$batch->batch_year,
            'governorate' => $this->lookups->governorates()[$batch->governorate_id] ?? null,
            'created_by' => $batch->creator?->name,
            'created_at' => $this->presenter->dateTime($batch->created_at),
        ];
    }

    /** @return array<string, mixed> */
    private function batchRow(ExternalCase $case, int $serial): array
    {
        $snapshot = (array) $case->person_snapshot;

        return [
            'serial' => $serial,
            'id' => $case->id,
            'person_name' => $snapshot['full_name'] ?? null,
            'national_id' => $snapshot['national_id'] ?? null,
            'family_size' => $case->family_size,
            'amount_text' => Money::format($case->amount, $case->currency),
            'outgoing' => $this->presenter->number($case),
        ];
    }

    /**
     * @param  LengthAwarePaginator<int, *>  $page
     * @return array<string, mixed>
     */
    private function paging(LengthAwarePaginator $page): array
    {
        return [
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }
}
