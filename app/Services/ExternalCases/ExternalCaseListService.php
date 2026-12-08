<?php

namespace App\Services\ExternalCases;

use App\Enums\ExternalCaseStatus;
use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseListRepository;
use App\Repositories\Contracts\ExternalPersonRepository;
use App\Services\Lookups\LookupMapCache;
use App\Support\GovernorateAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * What the list screen shows: one page of the requests the user may reach and the filter options. Names come from
 * the cached governorate map and one `whereIn` for the people of the page, never a JOIN or a query per row.
 */
class ExternalCaseListService
{
    public const PER_PAGE_OPTIONS = [25, 50, 100];

    public const DEFAULT_PER_PAGE = 50;

    public function __construct(
        private readonly ExternalCaseListRepository $list,
        private readonly ExternalPersonRepository $persons,
        private readonly ExternalCasePresenter $presenter,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null} */
    public function page(ExternalCaseListFilters $filters, User $user, int $perPage): array
    {
        $page = $this->list->paginate($filters, $user, min($perPage, max(self::PER_PAGE_OPTIONS)));

        return $this->shape($page);
    }

    /** @return array{statuses: list<array{value: string, label: string}>, governorates: list<array{id: int, name: string}>} */
    public function options(User $user): array
    {
        return [
            'statuses' => array_map(fn (ExternalCaseStatus $s): array => ['value' => $s->value, 'label' => $s->label()], ExternalCaseStatus::cases()),
            'governorates' => GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates)
                ? collect($this->lookups->governorates())->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all()
                : [],
        ];
    }

    /**
     * @param  LengthAwarePaginator<int, ExternalCase>  $page
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    private function shape(LengthAwarePaginator $page): array
    {
        return [
            'data' => $this->rows($page->items()),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }

    /**
     * @param  array<int, ExternalCase>  $cases
     * @return list<array<string, mixed>>
     */
    private function rows(array $cases): array
    {
        $names = $this->persons->namesByIds(array_values(array_unique(array_map(fn (ExternalCase $c): int => $c->external_person_id, $cases))));
        $governorates = $this->lookups->governorates();

        return array_map(fn (ExternalCase $case): array => [
            'id' => $case->id,
            'number' => $this->presenter->number($case),
            'person_name' => $names[$case->external_person_id] ?? null,
            'governorate' => $governorates[$case->governorate_id] ?? null,
            'letter_date' => $this->presenter->date($case->letter_date),
            'amount' => $case->amount,
            'currency' => $case->currency?->value,
            'currency_label' => $case->currency?->label(),
            'status' => ['value' => $case->status->value, 'label' => $case->status->label()],
            'created_at' => $this->presenter->dateTime($case->created_at),
        ], $cases);
    }
}
