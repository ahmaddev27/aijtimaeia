<?php

namespace App\Models;

use App\Enums\MartyrUpdateStatus;
use Carbon\CarbonInterface;
use Database\Factories\MartyrUpdateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The one update a family sent: the validated form (MartyrFormData::toArray()), applied to the record on approval only.
 *
 * @property int $id
 * @property int $martyr_id
 * @property MartyrUpdateStatus $status
 * @property array<string, mixed> $data
 * @property string|null $review_note
 * @property int|null $reviewed_by
 * @property CarbonInterface|null $reviewed_at
 * @property CarbonInterface|null $created_at
 */
#[Fillable(['martyr_id', 'status', 'data', 'review_note', 'reviewed_by', 'reviewed_at'])]
class MartyrUpdate extends Model
{
    /** @use HasFactory<MartyrUpdateFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => MartyrUpdateStatus::class, 'data' => 'array', 'reviewed_at' => 'datetime'];
    }

    /** @return BelongsTo<Martyr, $this> */
    public function martyr(): BelongsTo
    {
        return $this->belongsTo(Martyr::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
