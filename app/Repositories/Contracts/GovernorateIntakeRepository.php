<?php

namespace App\Repositories\Contracts;

use App\Models\Governorate;

interface GovernorateIntakeRepository
{
    /** @return list<array{id: int, name: string, intake_open: bool}> the active governorates by name */
    public function active(): array;

    public function lockById(int $id): ?Governorate;

    /** Whether the governorate takes requests from the public link; false for an unknown or closed one. */
    public function isOpen(int $id): bool;

    public function save(Governorate $governorate): void;
}
