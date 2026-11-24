<?php

namespace App\Repositories\Eloquent;

use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyRepository;
use Illuminate\Support\Collection;

class EloquentCaseStudyRepository implements CaseStudyRepository
{
    public function previousForPerson(int $personId, int $beforeId, int $limit): Collection
    {
        return CaseStudy::query()
            ->select(['id', 'person_id', 'person_snapshot', 'amount', 'currency', 'status', 'letter_date'])
            ->where('person_id', $personId)
            ->where('id', '<', $beforeId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();
    }
}
