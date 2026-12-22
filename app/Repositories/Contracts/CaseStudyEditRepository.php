<?php

namespace App\Repositories\Contracts;

use App\Models\CaseStudy;
use Illuminate\Support\Collection;

/** Writes behind editing and deleting a study. Call inside a transaction: the lock lasts until it ends. */
interface CaseStudyEditRepository
{
    /** The live study for the edit form, without a lock. */
    public function findById(int $id): ?CaseStudy;

    /** The live study with a row lock, or null when it does not exist or is soft-deleted. */
    public function lockById(int $id): ?CaseStudy;

    /**
     * The live studies among these ids, each with a row lock, taken in id order so two bulk deletes never wait on
     * each other in a circle. A study that does not exist or is soft-deleted is simply missing from the result.
     *
     * @param  list<int>  $ids
     * @return Collection<int, CaseStudy>
     */
    public function lockByIds(array $ids): Collection;

    /** @param  array<string, mixed>  $attributes */
    public function update(CaseStudy $study, array $attributes): CaseStudy;

    /** Soft delete: the row, and with it the outgoing number, stays reserved. */
    public function delete(CaseStudy $study): void;
}
