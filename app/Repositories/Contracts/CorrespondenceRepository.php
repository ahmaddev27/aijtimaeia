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
     * @param  list<array{case_study_id: int, amount: string, currency: string, full_name: string, national_id: string, phone: string|null, gender: string|null, task: string|null}>  $studies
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
     * The studies of one correspondence in the order they were added, read from the pivot snapshots only: nothing
     * of the study or the person is read again, so a reprint never changes.
     *
     * @return list<array{amount: string, currency: string, full_name: string, national_id: string, phone: string, gender: string|null, task: string}>
     */
    public function lines(int $correspondenceId): array;

    /**
     * The numbers of the correspondences each study appears in, oldest first, in one query.
     *
     * @param  list<int>  $studyIds
     * @return array<int, list<string>> study id => «number/year» list
     */
    public function numbersOfStudies(array $studyIds): array;

    /**
     * The correspondences one study appears in (id and «number/year»), oldest first, for the study page's reprint links.
     *
     * @return list<array{id: int, number: string}>
     */
    public function lettersOfStudy(int $studyId): array;
}
