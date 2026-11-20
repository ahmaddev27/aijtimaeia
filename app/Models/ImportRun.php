<?php

namespace App\Models;

use App\Enums\ImportRunStatus;
use Database\Factories\ImportRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['status', 'started_by', 'files', 'rows_read', 'rows_skipped_unchanged', 'rows_rejected', 'persons_created', 'persons_merged', 'duplicate_id_groups', 'invalid_ids', 'missing_ids', 'phones_discarded', 'lookups_created', 'reviews_created', 'stats', 'error_message', 'started_at', 'finished_at'])]
class ImportRun extends Model
{
    /** @use HasFactory<ImportRunFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => ImportRunStatus::class,
            'files' => 'array',
            'stats' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    /** @return HasMany<SourceRecord, $this> */
    public function sourceRecords(): HasMany
    {
        return $this->hasMany(SourceRecord::class);
    }
}
