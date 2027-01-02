<?php

namespace App\Repositories\Contracts;

use App\Models\Person;
use Illuminate\Database\Eloquent\Collection;

interface CouncilMemberRepository
{
    /**
     * The council role titles of these people, in one query; a person without such a role has no key.
     *
     * @param  list<int>  $personIds
     * @return array<int, list<string>>
     */
    public function titlesOf(array $personIds): array;

    /**
     * Living council members with no task, by keyset, ids only and under a row lock (inside a transaction).
     *
     * @return Collection<int, Person>
     */
    public function lockWithoutTask(int $afterId, int $limit): Collection;

    public function countWithoutTask(): int;

    /** Living council members whose task is another one than $councilTaskId (any task when it does not exist yet). */
    public function countWithOtherTask(?int $councilTaskId): int;

    /**
     * Gives the task to those of these people who still have none.
     *
     * @param  list<int>  $personIds
     */
    public function assignTask(array $personIds, int $taskId): void;
}
