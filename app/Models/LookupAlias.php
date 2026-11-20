<?php

namespace App\Models;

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

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
