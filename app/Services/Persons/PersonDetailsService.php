<?php

namespace App\Services\Persons;

use App\Jobs\RecordPersonView;
use App\Repositories\Contracts\PersonDetailsRepository;
use App\Services\Audit\AuditRowPresenter;
use App\Services\CaseStudyListService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\Paginator;

class PersonDetailsService
{
    private const HISTORY_PER_PAGE = 20;

    private const SOURCES_PER_PAGE = 10;

    public function __construct(
        private readonly PersonDetailsRepository $details,
        private readonly PersonDetailsPresenter $presenter,
        private readonly AuditRowPresenter $audit,
        private readonly CaseStudyListService $caseStudies,
    ) {}

    /**
     * What the details page shows at once: the person and the organisational roles (two queries).
     *
     * @return array{person: array<string, mixed>, roles: list<array<string, mixed>>}|null null when the person does not exist
     */
    public function details(int $personId): ?array
    {
        $person = $this->details->findPerson($personId);

        if ($person === null) {
            return null;
        }

        $openReviews = $person->getAttribute('has_open_review') ? $this->details->openReviewCounts($personId) : [];

        return [
            'person' => $this->presenter->person($person, $openReviews),
            'roles' => $this->details->rolesOf($personId)->map($this->presenter->role(...))->values()->all(),
        ];
    }

    /** @return array{data: list<array<string, mixed>>, page: int, has_more: bool} */
    public function history(int $personId, int $page): array
    {
        return $this->paged(
            $this->details->history($personId, $page, self::HISTORY_PER_PAGE),
            $this->audit->forScreen(...),
        );
    }

    /** @return array{data: list<array<string, mixed>>, page: int, has_more: bool} */
    public function sources(int $personId, int $page): array
    {
        return $this->paged(
            $this->details->sources($personId, $page, self::SOURCES_PER_PAGE),
            $this->presenter->source(...),
        );
    }

    /**
     * The person's live studies for the «دراسات الحالة» tab, newest first. Each amount keeps its own currency.
     *
     * @return list<array<string, mixed>>
     */
    public function caseStudies(int $personId): array
    {
        return $this->caseStudies->ofPerson($personId);
    }

    /** Queues the view entry; the payload is the two internal ids and the time, nothing else (FR-AUD-02). */
    public function recordView(int $personId, ?int $userId): void
    {
        RecordPersonView::dispatch($personId, $userId, CarbonImmutable::now());
    }

    /**
     * @param  Paginator<int, mixed>  $page
     * @param  callable(mixed): array<string, mixed>  $present
     * @return array{data: list<array<string, mixed>>, page: int, has_more: bool}
     */
    private function paged(Paginator $page, callable $present): array
    {
        return [
            'data' => array_map($present, $page->items()),
            'page' => $page->currentPage(),
            'has_more' => $page->hasMorePages(),
        ];
    }
}
