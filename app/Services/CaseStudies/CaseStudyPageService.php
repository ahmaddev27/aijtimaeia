<?php

namespace App\Services\CaseStudies;

use App\Repositories\Contracts\CaseStudyRepository;
use App\Services\Audit\AuditRowPresenter;

/** What the study page shows: the study from its snapshot, and its audit history a page at a time. */
class CaseStudyPageService
{
    private const HISTORY_PER_PAGE = 20;

    public function __construct(
        private readonly CaseStudyRepository $studies,
        private readonly CaseStudyPresenter $presenter,
        private readonly AuditRowPresenter $audit,
    ) {}

    /** @return array<string, mixed>|null null when the study does not exist or is deleted */
    public function find(int $id): ?array
    {
        $study = $this->studies->findForShow($id);

        return $study === null ? null : $this->presenter->show($study);
    }

    /** @return array{data: list<array<string, mixed>>, page: int, has_more: bool} */
    public function history(int $id, int $page): array
    {
        $entries = $this->studies->history($id, $page, self::HISTORY_PER_PAGE);

        return [
            'data' => array_map($this->audit->forScreen(...), $entries->items()),
            'page' => $entries->currentPage(),
            'has_more' => $entries->hasMorePages(),
        ];
    }
}
