<?php

namespace App\Services\Governorate;

use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\User;
use App\Repositories\Contracts\GovernorateLetterRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** What the governorate portal shows of its letters. Every read is bound to the account's governorate in the query. */
class GovernorateLetterPageService
{
    public const PER_PAGE = 20;

    /** More than a letter can hold, so the list never needs a second page. */
    private const SELECTABLE_LIMIT = 300;

    public function __construct(
        private readonly GovernorateLetterRepository $letters,
        private readonly MemberRequestRepository $requests,
        private readonly GovernorateLetterPresenter $presenter,
    ) {}

    /** @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null} */
    public function page(User $account): array
    {
        $page = $this->letters->paginateForGovernorate($account->portalGovernorateId(), self::PER_PAGE);

        return [
            'data' => array_map($this->presenter->row(...), $page->items()),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
        ];
    }

    /**
     * The approved requests that are in no letter, for the selection page.
     *
     * @return list<array<string, mixed>>
     */
    public function selectable(User $account): array
    {
        return $this->requests->approvedUnsent($account->portalGovernorateId(), self::SELECTABLE_LIMIT)
            ->map(fn (MemberRequest $request): array => [
                'id' => $request->id,
                'full_name' => $request->full_name,
                'phone' => $request->phone_primary,
                'family_size' => $request->family_size,
                'created_at' => $request->created_at?->toIso8601String(),
            ])->all();
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException the letter does not exist or belongs to another governorate
     */
    public function detail(User $account, int $id): array
    {
        return $this->presenter->detail($this->find($account, $id));
    }

    /** @throws ModelNotFoundException the letter does not exist or belongs to another governorate */
    public function find(User $account, int $id): GovernorateLetter
    {
        return $this->letters->findForGovernorate($id, $account->portalGovernorateId())
            ?? throw (new ModelNotFoundException)->setModel(GovernorateLetter::class, [$id]);
    }
}
