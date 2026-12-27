<?php

namespace App\Models;

use App\Enums\SavedListKind;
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
 * @property SavedListKind $kind
 * @property int|null $created_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property int|null $rows_count
 * @property int|null $people_count
 * @property int|null $waiting_count
 */
#[Fillable(['name', 'name_key', 'kind', 'created_by'])]
class SavedList extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => SavedListKind::class];
    }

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
