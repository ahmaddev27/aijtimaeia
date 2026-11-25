<?php

namespace App\Repositories\Contracts;

use App\Models\CaseStudy;
use Illuminate\Support\Collection;

interface CaseStudyRepository
{
    /**
     * The person's live studies created before the given one (smaller id), any status, the last $limit of them,
     * oldest first.
     *
     * @return Collection<int, CaseStudy>
     */
    public function previousForPerson(int $personId, int $beforeId, int $limit): Collection;
}
