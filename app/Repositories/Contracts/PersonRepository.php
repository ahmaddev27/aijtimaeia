<?php

namespace App\Repositories\Contracts;

use App\Models\Person;

interface PersonRepository
{
    /** Reads the person with a row lock; call inside a transaction. Soft-deleted people are included. */
    public function lockById(int $id): Person;

    /** Whether another person (deleted ones included) already holds this national id. */
    public function nationalIdTakenByOther(string $nationalId, int $exceptPersonId): bool;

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
