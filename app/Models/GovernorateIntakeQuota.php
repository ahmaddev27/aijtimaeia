<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $governorate_id
 * @property int $quota
 */
#[Fillable(['governorate_id', 'period', 'quota', 'set_by'])]
class GovernorateIntakeQuota extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['period' => 'date', 'quota' => 'integer'];
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }
}
