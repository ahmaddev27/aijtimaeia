<?php

namespace App\Models;

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CorrespondenceKind $kind
 * @property Currency $currency
 * @property string $total_amount
 */
#[Fillable([
    'kind', 'outgoing_number', 'outgoing_year', 'letter_date', 'governorate_id', 'governorate_name', 'currency', 'total_amount', 'studies_count',
    'reason', 'recipient_name', 'recipient_title', 'signatory_name', 'signatory_title',
    'second_signatory_name', 'second_signatory_title', 'created_by',
])]
class Correspondence extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => CorrespondenceKind::class,
            'currency' => Currency::class,
            'letter_date' => 'date',
            'total_amount' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
