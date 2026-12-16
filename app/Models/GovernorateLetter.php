<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\GovernorateLetterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A letter a governorate sent to the committee with the names of its approved requests. It is immutable once saved:
 * `snapshot` holds the names exactly as they were, so a reprint never changes (#255).
 *
 * @property int $id
 * @property int $governorate_id
 * @property int $letter_number
 * @property int $letter_year
 * @property CarbonImmutable $letter_date
 * @property string $governorate_name
 * @property string $account_name
 * @property string|null $note
 * @property int $requests_count
 * @property list<array{request_id: int, name: string, national_id: string, phone: string, region: string, summary: string, proposed_amount?: string, proposed_currency?: string}> $snapshot
 * @property CarbonImmutable|null $opened_at
 */
#[Fillable([
    'governorate_id', 'letter_number', 'letter_year', 'letter_date', 'governorate_name', 'account_name', 'note',
    'requests_count', 'snapshot', 'created_by', 'opened_at', 'opened_by',
])]
class GovernorateLetter extends Model
{
    /** @use HasFactory<GovernorateLetterFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'letter_date' => 'immutable_date',
            'snapshot' => 'array',
            'opened_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** `15/2026`: the number of the governorate's series and the year. */
    public function displayNumber(): string
    {
        return $this->letter_number.'/'.$this->letter_year;
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /** @return HasMany<MemberRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(MemberRequest::class, 'letter_id');
    }
}
