<?php

namespace App\Repositories\Eloquent;

use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyEditRepository;

class EloquentCaseStudyEditRepository implements CaseStudyEditRepository
{
    public function findById(int $id): ?CaseStudy
    {
        return CaseStudy::query()->find($id);
    }

    public function lockById(int $id): ?CaseStudy
    {
        return CaseStudy::query()->whereKey($id)->lockForUpdate()->first();
    }

    public function update(CaseStudy $study, array $attributes): CaseStudy
    {
        $study->update($attributes);

        return $study;
    }

    public function delete(CaseStudy $study): void
    {
        $study->delete();
    }
}
