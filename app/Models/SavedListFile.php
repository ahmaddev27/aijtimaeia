<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One worksheet that was saved into a list, known by the SHA-256 of its file so it is not saved twice.
 *
 * @property int $id
 * @property int $saved_list_id
 * @property string $file_sha256
 * @property int $sheet_index
 * @property string $file_name
 * @property int $rows_count
 * @property int $ignored_count
 * @property int|null $created_by
 */
#[Fillable(['saved_list_id', 'file_sha256', 'sheet_index', 'file_name', 'rows_count', 'ignored_count', 'created_by'])]
class SavedListFile extends Model
{
    /** @return BelongsTo<SavedList, $this> */
    public function savedList(): BelongsTo
    {
        return $this->belongsTo(SavedList::class);
    }

    /** @return HasMany<SavedListRow, $this> */
    public function rows(): HasMany
    {
        return $this->hasMany(SavedListRow::class);
    }
}
