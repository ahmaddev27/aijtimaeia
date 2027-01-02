<?php

namespace App\Services\Martyrs;

use App\Enums\MartyrLinkStatus;
use App\Models\Martyr;
use App\Repositories\Contracts\MartyrRepository;
use App\Repositories\Contracts\MartyrUpdateRepository;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** The props of the staff pages of the martyr records. */
class MartyrPageService
{
    public const PER_PAGE_OPTIONS = [25, 50, 100, 200];

    public const DEFAULT_PER_PAGE = 50;

    public function __construct(
        private readonly MartyrRepository $martyrs,
        private readonly MartyrUpdateRepository $updates,
        private readonly MartyrPresenter $presenter,
        private readonly MartyrPrefillBuilder $prefill,
        private readonly MartyrOptionsService $formOptions,
        private readonly MartyrViewService $views,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @return array<string, mixed> the list, its filters, choices and counts */
    public function index(MartyrFilters $filters, int $perPage): array
    {
        $page = $this->martyrs->paginate($filters, $perPage);

        return [
            'martyrs' => [
                'data' => array_map($this->presenter->row(...), $page->items()),
                'page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'from' => $page->firstItem(),
                'to' => $page->lastItem(),
            ],
            // The page's selects compare text values.
            'filters' => (object) [...array_map(strval(...), $filters->used()), 'per_page' => $perPage],
            'options' => $this->listOptions(),
            'counts' => $this->martyrs->countsByLinkStatus(),
            'bad_id_count' => $this->martyrs->countBadIds(),
        ];
    }

    /** @return array<string, mixed> */
    public function show(int $id, int $userId): array
    {
        $martyr = $this->opened($id, $userId);
        $pending = $this->updates->pendingFor($id);

        return [
            'martyr' => $this->presenter->detail($martyr),
            'pending' => $pending === null ? null : $this->presenter->pending($martyr, $pending),
            'history' => $this->updates->historyFor($id)->map($this->presenter->history(...))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function createForm(): array
    {
        return $this->form(null, [...$this->prefill->blank(), 'national_id' => '']);
    }

    /** @return array<string, mixed> */
    public function editForm(int $id, int $userId): array
    {
        $martyr = $this->opened($id, $userId);

        return $this->form(['id' => $martyr->id], [...$this->prefill->values($martyr), 'national_id' => (string) $martyr->national_id]);
    }

    /**
     * @param  array{id: int}|null  $martyr
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function form(?array $martyr, array $values): array
    {
        return ['martyr' => $martyr, 'values' => $values, 'options' => $this->formOptions->options()];
    }

    /** @throws ModelNotFoundException */
    private function opened(int $id, int $userId): Martyr
    {
        $martyr = $this->martyrs->findWithDetails($id) ?? throw (new ModelNotFoundException)->setModel(Martyr::class, [$id]);
        $this->views->record($martyr, $userId);

        return $martyr;
    }

    /** @return array<string, list<array{value: string, label: string}>> every governorate: old records may name a closed one */
    private function listOptions(): array
    {
        $governorates = $this->lookups->governorates();

        return [
            'governorates' => array_map(
                fn (int $id, string $name): array => ['value' => (string) $id, 'label' => $name],
                array_keys($governorates),
                array_values($governorates),
            ),
            'link_statuses' => array_map(
                fn (MartyrLinkStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
                MartyrLinkStatus::cases(),
            ),
        ];
    }
}
