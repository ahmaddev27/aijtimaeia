<?php

namespace App\Models;

use App\Enums\IntakeTicketStatus;
use Database\Factories\IntakeTicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The ticket number itself is never an attribute: only its HMAC and its encrypted copy are, and neither is
 * serialised (`$hidden`).
 *
 * @property IntakeTicketStatus $status
 * @property int $governorate_id
 * @property int $failed_attempts
 * @property int|null $verified_person_id
 * @property int|null $used_person_id
 * @property int|null $used_request_id
 * @property int|null $created_by
 * @property int|null $revoked_by
 * @property int|null $batch_id
 * @property string|null $note
 * @property string|null $active_code_hmac
 * @property string $code_encrypted
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon|null $last_failed_at
 * @property Carbon|null $revoked_at
 * @property Carbon $period
 * @property Carbon|null $created_at
 */
#[Fillable(['governorate_id', 'period', 'code_hmac', 'active_code_hmac', 'code_encrypted', 'expires_at', 'failed_attempts', 'last_failed_at', 'note', 'status', 'used_at', 'used_person_id', 'used_request_id', 'revoked_at', 'revoked_by', 'created_by', 'batch_id'])]
class IntakeTicket extends Model
{
    /** @use HasFactory<IntakeTicketFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $hidden = ['code_hmac', 'active_code_hmac', 'code_encrypted'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'active', 'failed_attempts' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'period' => 'date',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'last_failed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'status' => IntakeTicketStatus::class,
            'failed_attempts' => 'integer',
            'verified_person_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }
}
