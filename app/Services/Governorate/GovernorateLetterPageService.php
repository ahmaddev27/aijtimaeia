<?php

namespace App\Services\Governorate;

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\User;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\GovernorateLetterRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** What the governorate portal shows of its letters. Every read is bound to the account's governorate in the query. */
class GovernorateLetterPageService
{
    public const PER_PAGE = 20;

    /** Rows of one page of the selection list; the choice is kept across pages by the page. */
    public const SELECTABLE_PER_PAGE = 25;

    public function __construct(
        private readonly GovernorateLetterRepository $letters,
        private readonly MemberRequestRepository $requests,
        private readonly GovernorateLetterPresenter $presenter,
        private readonly CaseStudyRepository $studies,
        private readonly ProposalOutcomes $outcomes,
    ) {}

    /** @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null} */
    public function page(User $account): array
    {
        $page = $this->letters->paginateForGovernorate($account->portalGovernorateId(), self::PER_PAGE);

        return $this->paged($page, array_map($this->presenter->row(...), $page->items()));
    }

    /**
     * One page of the approved requests that are in no letter, for the selection page, narrowed by a name search.
     *
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    public function selectable(User $account, ?string $search = null): array
    {
        $page = $this->requests->approvedUnsent($account->portalGovernorateId(), $search, self::SELECTABLE_PER_PAGE);
        $rows = array_map(fn (MemberRequest $request): array => [
            'id' => $request->id,
            'full_name' => $request->full_name,
            'phone' => $request->phone_primary,
            'family_size' => $request->family_size,
            'created_at' => $request->created_at?->toIso8601String(),
        ], $page->items());

        return $this->paged($page, $rows);
    }

    /** @return list<array{value: string, label: string}> the currencies a proposed amount may be written in */
    public function currencies(): array
    {
        return array_map(fn (Currency $currency): array => ['value' => $currency->value, 'label' => $currency->label()], Currency::cases());
    }

    /**
     * @param  LengthAwarePaginator<int, *>  $page
     * @param  list<array<string, mixed>>  $rows
     * @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null}
     */
    private function paged(LengthAwarePaginator $page, array $rows): array
    {
        return [
            'data' => $rows,
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException the letter does not exist or belongs to another governorate
     */
    public function detail(User $account, int $id): array
    {
        $letter = $this->find($account, $id);

        return $this->presenter->detail($letter, null, [], $this->results($letter));
    }

    /**
     * The committee's answer to each proposed amount, from the studies of the letter (two keyed reads, whatever the
     * length of the letter). A letter sent before proposals existed has none, so it costs no read.
     *
     * @return array<int, array{status: string, label: string}|null> request id => answer
     */
    private function results(GovernorateLetter $letter): array
    {
        if (array_filter($letter->snapshot, fn (array $row): bool => isset($row['proposed_amount'])) === []) {
            return [];
        }

        return $this->studies->outcomesOfLetter((int) $letter->getKey())
            ->mapWithKeys(fn (CaseStudy $study): array => [(int) $study->getAttribute('request_id') => $this->outcomes->present($study)])
            ->all();
    }

    /** @throws ModelNotFoundException the letter does not exist or belongs to another governorate */
    public function find(User $account, int $id): GovernorateLetter
    {
        return $this->letters->findForGovernorate($id, $account->portalGovernorateId())
            ?? throw (new ModelNotFoundException)->setModel(GovernorateLetter::class, [$id]);
    }
}
