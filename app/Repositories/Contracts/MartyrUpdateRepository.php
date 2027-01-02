<?php

namespace App\Repositories\Contracts;

use App\Models\MartyrUpdate;
use Illuminate\Database\Eloquent\Collection;

interface MartyrUpdateRepository
{
    public function find(int $id): ?MartyrUpdate;

    /** Re-reads the row under a lock, so the update is decided once. */
    public function lockById(int $id): ?MartyrUpdate;

    public function pendingFor(int $martyrId): ?MartyrUpdate;

    /** @return Collection<int, MartyrUpdate> the one update of the martyr, or none, with its reviewer */
    public function historyFor(int $martyrId): Collection;

    /** @param array<string, mixed> $attributes */
    public function create(array $attributes): MartyrUpdate;

    /** @param array<string, mixed> $attributes */
    public function update(MartyrUpdate $update, array $attributes): void;
}
