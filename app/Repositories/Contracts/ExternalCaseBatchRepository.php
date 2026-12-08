<?php

namespace App\Repositories\Contracts;

use App\Models\ExternalCaseBatch;

interface ExternalCaseBatchRepository
{
    public function find(int $id): ?ExternalCaseBatch;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): ExternalCaseBatch;
}
