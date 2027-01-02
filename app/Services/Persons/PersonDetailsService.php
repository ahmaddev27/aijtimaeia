<?php

namespace App\Services\Persons;

use App\Enums\RoleSource;
use App\Models\PersonRole;
use App\Repositories\Contracts\PersonDetailsRepository;
use App\Services\Audit\AuditRowPresenter;
use App\Services\CaseStudyListService;
use App\Support\CouncilMembership;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;

class PersonDetailsService
{
    private const HISTORY_PER_PAGE = 20;

    private const SOURCES_PER_PAGE = 10;

    public function __construct(
        private readonly PersonDetailsRepository $details,
        private readonly PersonDetailsPresenter $presenter,
        private readonly AuditRowPresenter $audit,
        private readonly CaseStudyListService $caseStudies,
        private readonly PersonViewService $views,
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

        $roles = $this->details->rolesOf($personId);

        return [
            'person' => $this->withCouncil($this->presenter->person($person, $openReviews), $roles),
            'roles' => $roles->map($this->presenter->role(...))->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $person
     * @param  Collection<array-key, PersonRole>  $roles
     * @return array<string, mixed>
     */
    private function withCouncil(array $person, Collection $roles): array
    {
        $titles = $roles->where('source', RoleSource::Councils)->pluck('title')->all();

        return [...$person, 'org_task' => CouncilMembership::label($person['org_task'], $titles)];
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

    /** Queues the view entry once per user and person in the dedupe window; the payload is ids and the time (FR-AUD-02). */
    public function recordView(int $personId, ?int $userId): void
    {
        $this->views->record($personId, $userId);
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
