<?php

namespace App\Repositories\Contracts;

use App\Models\Correspondence;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** The `correspondences` table and its pivot `correspondence_case_studies`. */
interface CorrespondenceRepository
{
    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): Correspondence;

    /**
     * Writes the pivot rows in one statement.
     *
     * @param  list<array{case_study_id: int, amount: string, currency: string}>  $studies
     */
    public function addStudies(int $correspondenceId, array $studies): void;

    public function find(int $id): ?Correspondence;

    /**
     * One page of the list, newest first (the primary key serves the order).
     *
     * @return LengthAwarePaginator<int, Correspondence>
     */
    public function paginate(int $perPage): LengthAwarePaginator;

    /**
     * The studies of one correspondence in the order they were added: the amount and currency snapshot of the
     * pivot row with the person snapshot of the study (soft-deleted studies included, so a reprint never breaks).
     *
     * @return list<array{amount: string, currency: string, person_snapshot: array<string, mixed>}>
     */
    public function lines(int $correspondenceId): array;

    /**
     * The numbers of the correspondences each study appears in, oldest first, in one query.
     *
     * @param  list<int>  $studyIds
     * @return array<int, list<string>> study id => «number/year» list
     */
    public function numbersOfStudies(array $studyIds): array;
}
