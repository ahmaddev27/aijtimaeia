<?php

namespace App\Repositories\Contracts;

use App\Models\Governorate;

interface GovernorateIntakeRepository
{
    /** @return list<array{id: int, name: string, intake_open: bool}> the active governorates by name */
    public function active(): array;

    public function lockById(int $id): ?Governorate;

    public function save(Governorate $governorate): void;
}
