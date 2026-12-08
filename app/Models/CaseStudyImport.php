<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An imported case-study file (issue #253): who imported it, the SHA-256 of its bytes and how many studies it made.
 * It never holds a cell value or the file name.
 *
 * @property string $file_sha256
 * @property int $rows_count
 */
#[Fillable(['user_id', 'file_sha256', 'rows_count'])]
class CaseStudyImport extends Model
{
    /** Only the creation instant is kept. */
    public const UPDATED_AT = null;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CaseStudy, $this> */
    public function studies(): HasMany
    {
        return $this->hasMany(CaseStudy::class, 'import_id');
    }
}
