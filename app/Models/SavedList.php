<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named list of people read from a file. The counts are there only where the repository counted them.
 *
 * @property int $id
 * @property string $name
 * @property string $name_key
 * @property int|null $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property int|null $rows_count
 * @property int|null $people_count
 * @property int|null $differs_count
 * @property int|null $missing_count
 * @property int|null $choose_count
 */
#[Fillable(['name', 'name_key', 'created_by'])]
class SavedList extends Model
{
    /** @return HasMany<SavedListFile, $this> */
    public function files(): HasMany
    {
        return $this->hasMany(SavedListFile::class);
    }

    /** @return HasMany<SavedListRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(SavedListRow::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
