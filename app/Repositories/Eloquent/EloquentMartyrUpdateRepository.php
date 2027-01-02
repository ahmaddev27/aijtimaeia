<?php

namespace App\Repositories\Eloquent;

use App\Enums\MartyrUpdateStatus;
use App\Models\MartyrUpdate;
use App\Repositories\Contracts\MartyrUpdateRepository;
use Illuminate\Database\Eloquent\Collection;

class EloquentMartyrUpdateRepository implements MartyrUpdateRepository
{
    public function find(int $id): ?MartyrUpdate
    {
        return MartyrUpdate::query()->find($id);
    }

    public function lockById(int $id): ?MartyrUpdate
    {
        return MartyrUpdate::query()->lockForUpdate()->find($id);
    }

    public function pendingFor(int $martyrId): ?MartyrUpdate
    {
        return MartyrUpdate::query()->where('martyr_id', $martyrId)->where('status', MartyrUpdateStatus::Pending)->first();
    }

    public function historyFor(int $martyrId): Collection
    {
        return MartyrUpdate::query()->with('reviewer')->where('martyr_id', $martyrId)->get();
    }

    public function create(array $attributes): MartyrUpdate
    {
        return MartyrUpdate::query()->create($attributes);
    }

    public function update(MartyrUpdate $update, array $attributes): void
    {
        $update->fill($attributes)->save();
    }
}
