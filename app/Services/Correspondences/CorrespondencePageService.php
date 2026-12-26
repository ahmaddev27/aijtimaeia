<?php

namespace App\Services\Correspondences;

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\Permission;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Repositories\Contracts\CorrespondenceStudyRepository;
use App\Services\CaseStudies\CaseStudyPresenter;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\SearchQueryClassifier;
use App\Support\GovernorateAccess;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * What the correspondence screens show: the list of letters and the studies a new group may take. Names come from
 * the cached governorate map and the studies' frozen snapshots.
 */
class CorrespondencePageService
{
    public const PER_PAGE = 50;

    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly CorrespondenceStudyRepository $studies,
        private readonly CaseStudyPresenter $presenter,
        private readonly SearchQueryClassifier $classifier,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @return array<string, mixed> */
    public function list(User $viewer, int $perPage = self::PER_PAGE): array
    {
        $page = $this->letters->paginate($perPage);
        $items = collect($page->items());
        $editable = $this->editableIds($items, $viewer);

        return [
            ...$this->paging($page),
            'data' => $items->map(fn (Correspondence $letter): array => [
                ...$this->row($letter),
                'can_edit' => isset($editable[(int) $letter->getKey()]),
            ])->values()->all(),
        ];
    }

    /**
     * The letters of this page the viewer may open for editing: a humanitarian one (no study rows) also needs the right
     * to view its case, governorate included.
     *
     * @param  Collection<int, Correspondence>  $letters
     * @return array<int, int> the allowed ids as keys
     */
    private function editableIds(Collection $letters, User $viewer): array
    {
        if (! $viewer->can(Permission::CorrespondencesCreate->value)) {
            return [];
        }

        $idOf = fn (Correspondence $letter): int => (int) $letter->getKey();
        $withStudies = array_flip($this->letters->lettersWithStudies($letters->map($idOf)->values()->all()));
        $editable = $letters->filter(
            fn (Correspondence $letter): bool => isset($withStudies[$idOf($letter)]) || $this->mayViewCaseOf($viewer, $letter),
        );

        return array_flip($editable->map($idOf)->values()->all());
    }

    /** The list's copy of ExternalCasePolicy::view, so no link leads to a 403. */
    private function mayViewCaseOf(User $viewer, Correspondence $letter): bool
    {
        return $viewer->can(Permission::ExternalCasesView->value)
            && GovernorateAccess::permits($viewer, Permission::ExternalCasesAllGovernorates, (int) $letter->governorate_id);
    }

    /**
     * One page of the eligible studies of a currency, all governorates or one; a study that already has its letter is not among them.
     *
     * @return array<string, mixed>
     */
    public function candidates(?int $governorateId, Currency $currency, ?string $search, int $perPage = self::PER_PAGE): array
    {
        $page = $this->studies->eligiblePage($governorateId, $currency, $this->classifier->classify($search), $perPage);
        $items = collect($page->items());

        return [
            ...$this->paging($page),
            'data' => $items->map(fn (CaseStudy $study): array => $this->candidate($study))->values()->all(),
        ];
    }

    /** @return array{governorates: list<array{id: int, name: string}>, currencies: list<array{value: string, label: string}>} */
    public function options(): array
    {
        return [
            'governorates' => collect($this->lookups->governorates())
                ->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            'currencies' => array_map(
                fn (Currency $currency): array => ['value' => $currency->value, 'label' => $currency->label()],
                Currency::cases(),
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function row(Correspondence $letter): array
    {
        return [
            'id' => $letter->id,
            'number' => $letter->outgoing_number.'/'.$letter->outgoing_year,
            'date' => $this->presenter->date($letter->letter_date),
            'kind' => $letter->kind->value,
            'kind_label' => $letter->kind->label(),
            'governorate' => $letter->governorate_name ?? ($letter->kind === CorrespondenceKind::Group ? __('correspondences.several_governorates') : null),
            'currency_label' => $letter->currency->label(),
            'total_text' => Money::exact($letter->total_amount, $letter->currency),
            'studies_count' => $letter->studies_count,
        ];
    }

    /** @return array<string, mixed> */
    private function candidate(CaseStudy $study): array
    {
        $snapshot = (array) $study->getAttribute('person_snapshot');

        return [
            'id' => $study->id,
            'number' => $this->presenter->number($study),
            'date' => $this->presenter->date($study->letter_date),
            'name' => $snapshot['full_name'] ?? null,
            'national_id' => $snapshot['national_id'] ?? null,
            'phone' => $snapshot['phone_primary'] ?? null,
            'governorate' => $study->governorate_id === null ? null : ($this->lookups->governorates()[$study->governorate_id] ?? null),
            'amount_text' => $study->amount === null || $study->currency === null ? Money::PLACEHOLDER : Money::exact((string) $study->amount, $study->currency),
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
