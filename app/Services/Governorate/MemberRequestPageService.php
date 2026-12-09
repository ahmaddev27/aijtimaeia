<?php

namespace App\Services\Governorate;

use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Models\MemberRequest;
use App\Models\User;
use App\Repositories\Contracts\MemberRequestRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * What the governorate portal shows of the member requests. Every read is bound to the governorate of the signed-in
 * account in the query itself, so a request of another governorate does not exist for it (404), whatever the URL.
 */
class MemberRequestPageService
{
    public const PER_PAGE = 20;

    public function __construct(
        private readonly MemberRequestRepository $requests,
        private readonly MemberRequestPresenter $presenter,
    ) {}

    /** @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null} */
    public function page(User $account, MemberRequestFilters $filters): array
    {
        $page = $this->requests->paginateForGovernorate($account->portalGovernorateId(), $filters, self::PER_PAGE);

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

    /** @return list<array{value: string, label: string}> */
    public function statusOptions(): array
    {
        return array_map(fn (MemberRequestStatus $status): array => ['value' => $status->value, 'label' => $status->label()], MemberRequestStatus::cases());
    }

    /** @return list<array{value: string, label: string}> */
    public function sourceOptions(): array
    {
        return array_map(fn (MemberRequestSource $source): array => ['value' => $source->value, 'label' => $source->label()], MemberRequestSource::cases());
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException the request does not exist or belongs to another governorate
     */
    public function detail(User $account, int $id): array
    {
        $request = $this->requests->findForGovernorate($id, $account->portalGovernorateId())
            ?? throw (new ModelNotFoundException)->setModel(MemberRequest::class, [$id]);

        return $this->presenter->detail($request);
    }
}
