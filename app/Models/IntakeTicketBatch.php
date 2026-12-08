<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One generation of tickets: a governorate, a month, how many were made and by whom.
 *
 * @property int $id
 * @property int $governorate_id
 * @property int $ticket_count
 * @property int|null $created_by
 * @property Carbon $period
 * @property Carbon $created_at
 */
#[Fillable(['governorate_id', 'period', 'ticket_count', 'created_by'])]
class IntakeTicketBatch extends Model
{
    public const UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['period' => 'date', 'ticket_count' => 'integer', 'created_at' => 'datetime'];
    }
}
