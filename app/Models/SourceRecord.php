<?php

namespace App\Models;

use App\Enums\RoleSource;
use Database\Factories\SourceRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property RoleSource $source
 */
#[Fillable(['import_run_id', 'source', 'source_file', 'sheet_name', 'row_number', 'row_hash', 'raw_data', 'outcome', 'person_id'])]
class SourceRecord extends Model
{
    /** @use HasFactory<SourceRecordFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'source' => RoleSource::class,
            'raw_data' => 'array',
        ];
    }

    /** @return BelongsTo<ImportRun, $this> */
    public function importRun(): BelongsTo
    {
        return $this->belongsTo(ImportRun::class, 'import_run_id');
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
