<?php

namespace App\Models;

use App\Support\ArabicNormalizer;
use Database\Factories\LookupAliasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'scope_id', 'alias', 'alias_normalized', 'target_id', 'created_by'])]
class LookupAlias extends Model
{
    /** @use HasFactory<LookupAliasFactory> */
    use HasFactory;

    /** Keeps `alias_normalized` equal to forSearch(alias) on every save, so it is never typed in. */
    protected static function booted(): void
    {
        static::saving(function (self $alias): void {
            $alias->alias_normalized = ArabicNormalizer::forSearch($alias->alias);
        });
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
