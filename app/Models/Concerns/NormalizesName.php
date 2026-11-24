<?php

namespace App\Models\Concerns;

use App\Support\ArabicNormalizer;

/**
 * Keeps `name_normalized` equal to ArabicNormalizer::forSearch(name) on every save, so it is never typed in.
 * Bulk writes (upsert) skip model events; they compute it themselves.
 */
trait NormalizesName
{
    protected static function bootNormalizesName(): void
    {
        static::saving(function (self $model): void {
            $model->name_normalized = ArabicNormalizer::forSearch($model->name);
        });
    }
}
