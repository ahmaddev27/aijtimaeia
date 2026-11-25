<?php

namespace App\Repositories\Contracts;

use App\Models\CaseStudy;

interface DisbursementRepository
{
    /** The live study with this outgoing number and year (the unique index), with its creator, disburser and rejecter. */
    public function findByOutgoingNumber(int $number, int $year): ?CaseStudy;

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
