<?php

namespace App\Repositories\Eloquent;

use App\Models\ExternalCaseBatch;
use App\Repositories\Contracts\ExternalCaseBatchRepository;

class EloquentExternalCaseBatchRepository implements ExternalCaseBatchRepository
{
    private const COLUMNS = ['id', 'batch_number', 'batch_year', 'governorate_id', 'created_by', 'created_at', 'updated_at'];

    public function find(int $id): ?ExternalCaseBatch
    {
        return ExternalCaseBatch::query()->select(self::COLUMNS)->find($id);
    }

    public function create(array $attributes): ExternalCaseBatch
    {
        return ExternalCaseBatch::query()->create($attributes);
    }
}
