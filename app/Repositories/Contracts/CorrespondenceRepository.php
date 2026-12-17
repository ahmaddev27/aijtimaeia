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
     * The current letter of each of these studies, in one query: its latest correspondence made at or after the
     * study's last disbursement (any letter while it has no disbursement date). A study with none is absent.
     * With `$lock` the read is a locking read, so it sees the latest committed rows whatever the transaction's
     * snapshot (the create path uses it after locking the studies).
     *
     * @param  list<int>  $studyIds
     * @return array<int, array{id: int, number: string}> study id => the letter's id and «number/year»
     */
    public function currentLetters(array $studyIds, bool $lock = false): array;
}
