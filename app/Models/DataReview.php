<?php

namespace App\Models;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\Gender;
use App\Enums\RoleSource;
use Database\Factories\DataReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property DataReviewType $type
 * @property DataReviewStatus $status
 * @property ?RoleSource $existing_source
 * @property ?RoleSource $incoming_source
 * @property ?Carbon $resolved_at
 */
#[Fillable(['type', 'status', 'person_id', 'field', 'existing_value', 'incoming_value', 'existing_source', 'incoming_source', 'import_run_id', 'source_record_id', 'review_key', 'resolution', 'resolution_note', 'resolved_by', 'resolved_at'])]
class DataReview extends Model
{
    /** @use HasFactory<DataReviewFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'type' => DataReviewType::class,
            'status' => DataReviewStatus::class,
            'existing_source' => RoleSource::class,
            'incoming_source' => RoleSource::class,
            'resolved_at' => 'datetime',
        ];
    }

    /** Values stay stored raw (resolving writes them back); screens and exports show the Arabic label. */
    public function displayValue(?string $value): ?string
    {
        if ($this->field === 'gender' && $value !== null) {
            return Gender::tryFrom($value)?->label() ?? $value;
        }

        return $value;
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<ImportRun, $this> */
    public function importRun(): BelongsTo
    {
        return $this->belongsTo(ImportRun::class, 'import_run_id');
    }

    /** @return BelongsTo<SourceRecord, $this> */
    public function sourceRecord(): BelongsTo
    {
        return $this->belongsTo(SourceRecord::class, 'source_record_id');
    }

    /** @return BelongsTo<User, $this> */
    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }
}
