<?php

namespace App\Services\Governorate;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\LetterStatus;
use App\Enums\Permission;
use App\Models\GovernorateLetter;
use App\Models\MemberRequest;
use App\Models\User;
use App\Repositories\Contracts\GovernorateLetterRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/** What the committee sees of the letters the governorates sent: the list, a letter with its names, and its requests. */
class IncomingLetterPageService
{
    public const PER_PAGE = 20;

    public function __construct(
        private readonly GovernorateLetterRepository $letters,
        private readonly MemberRequestRepository $requests,
        private readonly GovernorateLetterPresenter $presenter,
        private readonly MemberRequestPresenter $requestPresenter,
        private readonly LookupMapCache $lookups,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{data: list<array<string, mixed>>, page: int, last_page: int, per_page: int, total: int, from: int|null, to: int|null} */
    public function page(IncomingLetterFilters $filters): array
    {
        $page = $this->letters->paginateAll($filters, self::PER_PAGE);

        return [
            'data' => array_map($this->presenter->incomingRow(...), $page->items()),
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
        return array_map(fn (LetterStatus $status): array => ['value' => $status->value, 'label' => $status->label()], LetterStatus::cases());
    }

    /** @return list<array{id: int, name: string}> */
    public function governorateOptions(): array
    {
        return array_map(fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($this->lookups->governorates()), array_values($this->lookups->governorates()));
    }

    /**
     * The letter with its names and, for each, whether the committee finished it. The first opening is recorded.
     *
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException no such letter
     */
    public function open(User $user, int $id): array
    {
        $letter = $this->withProgress($id);

        if ($letter->opened_at === null && $this->letters->markOpened($id, (int) $user->getKey())) {
            $this->audit->event(AuditLogName::Intake, AuditEvent::Viewed, $letter, ['opened' => true]);
            $letter = $this->withProgress($id);
        }

        $progress = $this->requests->progressOfLetter($id);
        $processed = $progress->mapWithKeys(fn (MemberRequest $request): array => [(int) $request->id => $request->processed_at !== null])->all();
        $status = $this->presenter->status($letter);

        return [
            ...$this->presenter->detail($letter, $processed, $this->studyLinks($user, $progress)),
            'status' => $status->value,
            'status_label' => $status->label(),
        ];
    }

    /**
     * The study each request made, for a viewer who may open studies; nobody else is told which study it is.
     *
     * @param  Collection<int, MemberRequest>  $progress
     * @return array<int, int> request id => study id
     */
    private function studyLinks(User $user, Collection $progress): array
    {
        if (! $user->can(Permission::CaseStudiesView->value)) {
            return [];
        }

        return $progress->whereNotNull('case_study_id')
            ->mapWithKeys(fn (MemberRequest $request): array => [(int) $request->id => (int) $request->case_study_id])->all();
    }

    /**
     * A request of the letter, read only.
     *
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException the request is not in that letter
     */
    public function request(int $letterId, int $requestId): array
    {
        $request = $this->requests->findInLetter($requestId, $letterId)
            ?? throw (new ModelNotFoundException)->setModel(MemberRequest::class, [$requestId]);

        return $this->requestPresenter->detail($request);
    }

    /**
     * The saved letter, for printing.
     *
     * @throws ModelNotFoundException no such letter
     */
    public function find(int $id): GovernorateLetter
    {
        return $this->letters->find($id) ?? throw (new ModelNotFoundException)->setModel(GovernorateLetter::class, [$id]);
    }

    public function unopenedCount(): int
    {
        return $this->letters->unopenedCount();
    }

    private function withProgress(int $id): GovernorateLetter
    {
        return $this->letters->findWithProgress($id) ?? throw (new ModelNotFoundException)->setModel(GovernorateLetter::class, [$id]);
    }
}
