<?php

namespace App\Repositories\Contracts;

use App\Models\CaseStudy;
use App\Services\Search\SearchQuery;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

interface DisbursementRepository
{
    /** The live study with this outgoing number and year (the unique index), with its creator, disburser and rejecter. */
    public function findByOutgoingNumber(int $number, int $year): ?CaseStudy;

    /**
     * One page of the live studies of the persons matching a national ID or a name: pending first, then newest.
     * Only the columns a result row shows are read; the person comes from the study's own snapshot.
     *
     * @return LengthAwarePaginator<int, CaseStudy>
     */
    public function searchByPerson(SearchQuery $person, int $page, int $perPage): LengthAwarePaginator;

    /** How many live studies wait for a decision (idx_case_studies_status_created). */
    public function pendingCount(): int;

    /**
     * The newest studies disbursed in [from, to), with the columns a result row shows (idx_case_studies_disbursed_at).
     *
     * @return Collection<int, CaseStudy>
     */
    public function disbursedBetween(CarbonInterface $from, CarbonInterface $to, int $limit): Collection;

    /** The live study with this id, loaded like findByOutgoingNumber(). */
    public function findForCard(int $id): ?CaseStudy;

    /** The live study locked for the rest of the transaction, with the columns a status change reads and clears. */
    public function lockForTransition(int $id): ?CaseStudy;

    /**
     * Saves the new status and its fields on a study returned by lockForTransition().
     *
     * @param  array<string, mixed>  $attributes
     */
    public function applyTransition(CaseStudy $study, array $attributes): void;
}
