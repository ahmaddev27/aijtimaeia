<?php

namespace App\Models;

use Database\Factories\ExternalCaseBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['batch_number', 'batch_year', 'governorate_id', 'created_by'])]
class ExternalCaseBatch extends Model
{
    /** @use HasFactory<ExternalCaseBatchFactory> */
    use HasFactory;

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<ExternalCase, $this> */
    public function cases(): HasMany
    {
        return $this->hasMany(ExternalCase::class, 'batch_id');
    }
}
