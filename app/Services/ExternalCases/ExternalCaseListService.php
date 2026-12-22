<?php

namespace App\Services\ExternalCases;

use App\Enums\ExternalCaseStatus;
use App\Enums\ListDateBasis;
use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseListRepository;
use App\Services\Correspondences\ExternalCaseLetterStateService;
use App\Services\Lookups\LookupMapCache;
use App\Support\GovernorateAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * What the list screen shows: one page of the requests the user may reach and the filter options. The rows are
 * shaped by ExternalCaseListRows, which the export shares.
 */
class ExternalCaseListService
{
    public const PER_PAGE_OPTIONS = [25, 50, 100, 200];

    public const DEFAULT_PER_PAGE = 50;

    public function __construct(
        private readonly ExternalCaseListRepository $list,
        private readonly ExternalCaseListRows $rows,
        private readonly ExternalCaseLetterStateService $letters,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null} */
    public function page(ExternalCaseListFilters $filters, User $user, int $perPage): array
    {
        $page = $this->list->paginate($filters, $user, min($perPage, max(self::PER_PAGE_OPTIONS)));

        return $this->shape($page, (bool) $user->can(Permission::CorrespondencesCreate->value));
    }

    /** @return array{statuses: list<array{value: string, label: string}>, date_bases: list<array{value: string, label: string}>, governorates: list<array{id: int, name: string}>} */
    public function options(User $user): array
    {
        return [
            'statuses' => array_map(fn (ExternalCaseStatus $s): array => ['value' => $s->value, 'label' => $s->label()], ExternalCaseStatus::cases()),
            'date_bases' => ListDateBasis::options(ListDateBasis::forExternalCases()),
            'governorates' => GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates)
                ? collect($this->lookups->governorates())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all()
                : [],
        ];
    }

    /**
     * @param  LengthAwarePaginator<int, ExternalCase>  $page
     * @param  bool  $withLetters  only a user who may make letters sees the letter icons, so only then are the letters read
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    private function shape(LengthAwarePaginator $page, bool $withLetters): array
    {
        $rows = $this->rows->present($page->items());

        return [
            // The current letter of each disbursed row, in one query, and what each row's icon can do about it.
            'data' => $withLetters ? $this->letters->annotate($rows) : $rows,
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }
}
