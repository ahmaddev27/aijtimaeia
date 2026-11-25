<?php

namespace App\Repositories\Contracts;

use App\Models\CaseStudy;

/** Writes behind editing and deleting a study. Call inside a transaction: the lock lasts until it ends. */
interface CaseStudyEditRepository
{
    /** The live study for the edit form, without a lock. */
    public function findById(int $id): ?CaseStudy;

    /** The live study with a row lock, or null when it does not exist or is soft-deleted. */
    public function lockById(int $id): ?CaseStudy;

    /** @param  array<string, mixed>  $attributes */
    public function update(CaseStudy $study, array $attributes): CaseStudy;

    /** Soft delete: the row, and with it the outgoing number, stays reserved. */
    public function delete(CaseStudy $study): void;
}
