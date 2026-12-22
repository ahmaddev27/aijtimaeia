<?php

namespace App\Repositories\Eloquent;

use App\Models\CaseStudy;
use App\Repositories\Contracts\CaseStudyEditRepository;
use Illuminate\Support\Collection;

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

    public function lockByIds(array $ids): Collection
    {
        return CaseStudy::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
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
