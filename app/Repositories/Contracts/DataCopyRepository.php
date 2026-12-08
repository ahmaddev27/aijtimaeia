<?php

namespace App\Repositories\Contracts;

use App\Enums\LookupType;
use App\Models\Person;
use App\Models\PersonRole;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;

/** Reads the registry for the full data copy: keyset batches of people and roles, and the lookup tables row by row. */
interface DataCopyRepository
{
    /**
     * People that are not deleted, in `id` order, after $afterId (keyset on the primary key).
     *
     * @return list<Person>
     */
    public function personBatch(int $afterId, int $limit): array;

    /**
     * Roles of people that are not deleted, in `id` order, after $afterId. Each carries `person_national_id` and
     * `person_name`, read by one join so no query runs per role.
     *
     * @return list<PersonRole>
     */
    public function roleBatch(int $afterId, int $limit): array;

    /** @return LazyCollection<int, Model> one lookup table in `id` order, with its parent id and `is_active` */
    public function lookupRows(LookupType $type): LazyCollection;

    /** Every person row, soft-deleted ones included: what a SQL copy holds. */
    public function countPersons(): int;

    /** Every role row. */
    public function countRoles(): int;
}
