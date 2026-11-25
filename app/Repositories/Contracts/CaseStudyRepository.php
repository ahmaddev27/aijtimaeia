<?php

namespace App\Repositories\Contracts;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Person;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

interface CaseStudyRepository
{
    /**
     * The person's live studies created before the given one (smaller id), any status, the last $limit of them,
     * oldest first.
     *
     * @return Collection<int, CaseStudy>
     */
    public function previousForPerson(int $personId, int $beforeId, int $limit): Collection;

    /**
     * The person's live studies with this status, newest first.
     *
     * @return Collection<int, CaseStudy>
     */
    public function ofPersonWithStatus(int $personId, CaseStudyStatus $status, int $limit): Collection;

    /** @param  array<string, mixed>  $attributes */
    public function insert(array $attributes): CaseStudy;

    /** The study with the names of the users who created, disbursed or rejected it; null when missing or deleted. */
    public function findForShow(int $id): ?CaseStudy;

    /**
     * The audit entries of one study, newest first.
     *
     * @return Paginator<int, Activity>
     */
    public function history(int $id, int $page, int $perPage): Paginator;

    /** The person who holds this normalized national id, a soft-deleted one included (the form must tell them apart). */
    public function personByNationalId(string $nationalId): ?Person;

    /** The person, a soft-deleted one included. */
    public function personById(int $id): ?Person;
}
