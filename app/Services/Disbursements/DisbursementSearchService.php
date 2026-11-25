<?php

namespace App\Services\Disbursements;

use App\Enums\DisbursementSearchKind;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\DisbursementRepository;
use App\Services\CaseStudies\DisbursementSearchRowPresenter;
use App\Services\DisbursementService;
use App\Services\Search\DisbursementSearchQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Answers the approval-screen box. An outgoing number gives its card. A national ID or a name gives the card when
 * exactly one study matches and a page of rows otherwise (pending first, then newest).
 */
class DisbursementSearchService
{
    public const PER_PAGE = 25;

    public function __construct(
        private readonly DisbursementService $disbursements,
        private readonly DisbursementRepository $studies,
        private readonly DisbursementCardService $cards,
        private readonly DisbursementSearchRowPresenter $rows,
    ) {}

    /** @return array{card: array<string, mixed>|null, results: array<string, mixed>|null} */
    public function run(DisbursementSearchQuery $search, int $page, User $viewer): array
    {
        if ($search->kind === DisbursementSearchKind::OutgoingNumber) {
            return $this->answer($this->disbursements->findByOutgoingNumber($search->outgoingInput), $viewer);
        }

        if ($search->person === null || ! $search->kind->searchesPersons()) {
            return ['card' => null, 'results' => null];
        }

        $found = $this->page($search, $page);

        return $found->total() === 1
            ? $this->answer($this->disbursements->find($found->items()[0]->id), $viewer)
            : ['card' => null, 'results' => $this->results($found)];
    }

    /** @return array{card: array<string, mixed>|null, results: null} */
    private function answer(?CaseStudy $study, User $viewer): array
    {
        return ['card' => $study === null ? null : $this->cards->build($study, $viewer), 'results' => null];
    }

    /** @return LengthAwarePaginator<int, CaseStudy> */
    private function page(DisbursementSearchQuery $search, int $page): LengthAwarePaginator
    {
        $person = $search->person ?? throw new \LogicException('A person search needs its person query.');
        $found = $this->studies->searchByPerson($person, $page, self::PER_PAGE);

        // A page past the end shows the last page instead of an empty one.
        return $found->items() === [] && $found->total() > 0
            ? $this->studies->searchByPerson($person, $found->lastPage(), self::PER_PAGE)
            : $found;
    }

    /**
     * @param  LengthAwarePaginator<int, CaseStudy>  $found
     * @return array<string, mixed>
     */
    private function results(LengthAwarePaginator $found): array
    {
        return [
            'data' => array_map($this->rows->present(...), $found->items()),
            'total' => $found->total(),
            'current_page' => $found->currentPage(),
            'per_page' => $found->perPage(),
            'last_page' => $found->lastPage(),
        ];
    }
}
