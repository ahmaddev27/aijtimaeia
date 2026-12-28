<?php

namespace App\Repositories\Contracts;

use App\Models\Person;
use Illuminate\Database\Eloquent\Collection;

interface PersonRepository
{
    /** Reads the person with a row lock; call inside a transaction. Soft-deleted people are included. */
    public function lockById(int $id): Person;

    /** Whether another person (deleted ones included) already holds this national id. */
    public function nationalIdTakenByOther(string $nationalId, int $exceptPersonId): bool;

    /** The person with this national id, a soft-deleted one included. */
    public function findByNationalId(string $nationalId): ?Person;

    /** The person stored with this id although it fails the check digit, a live one first, a soft-deleted one included. */
    public function findByUncheckedId(string $nationalId): ?Person;

    /** The id of the person with this national id when not soft-deleted and in the governorate; one indexed read. */
    public function activeIdInGovernorateByNationalId(string $nationalId, int $governorateId): ?int;

    /**
     * The people with these national ids who are not soft-deleted and sit in the governorate, one query on the unique
     * national id index, with only the columns a governorate case is built from. An id of another governorate or
     * outside the registry is simply absent.
     *
     * @param  list<string>  $nationalIds
     * @return Collection<int, Person>
     */
    public function activeInGovernorateByNationalIds(array $nationalIds, int $governorateId): Collection;

    /**
     * The same people by an id stored as typed because it fails the check digit, the oldest record first.
     *
     * @param  list<string>  $nationalIds
     * @return Collection<int, Person>
     */
    public function uncheckedInGovernorateByNationalIds(array $nationalIds, int $governorateId): Collection;

    /** Whether the person is not soft-deleted and sits in the governorate. */
    public function isActiveInGovernorate(int $personId, int $governorateId): bool;

    /**
     * The columns the public form is prefilled with, by primary key; null when the person is gone or soft-deleted.
     * Only these columns are read: the national id never is.
     */
    public function findForIntakePrefill(int $id): ?Person;

    /**
     * Name and national id of the people, one query; soft-deleted people are included, because a record that was
     * made for them still shows who it was for.
     *
     * @param  list<int>  $ids
     * @return array<int, array{name: string, national_id: string|null}> by person id
     */
    public function labelsByIds(array $ids): array;

    /** A person who is not soft-deleted; null when none. */
    public function findActive(int $id): ?Person;

    /**
     * The people who are not soft-deleted, read in one query under a row lock (inside a transaction), with the columns
     * a case study and its printed snapshot are built from. A gone or deleted person is simply absent.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Person> keyed by id
     */
    public function lockActiveByIds(array $ids): Collection;

    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): Person;

    /** Whether the person has a case study that is not soft-deleted. */
    public function hasLiveCaseStudy(Person $person): bool;

    /** Whether any member request (in any status) points at the person. */
    public function hasMemberRequest(Person $person): bool;

    public function softDelete(Person $person): void;

    public function restore(Person $person): void;

    /** @param  array<string, mixed>  $attributes */
    public function update(Person $person, array $attributes): Person;

    public function governorateIdByName(string $normalizedName): ?int;

    /** The sector with this name, inside the governorate when one is given; null when none or more than one matches. */
    public function sectorIdByName(string $normalizedName, ?int $governorateId): ?int;

    /** The region with this name, inside the sector when one is given; null when none or more than one matches. */
    public function regionIdByName(string $normalizedName, ?int $sectorId): ?int;

    /** Whether the sector sits in the governorate and the region in the sector (null levels are skipped). */
    public function hierarchyIsConsistent(?int $governorateId, ?int $sectorId, ?int $regionId): bool;
}
