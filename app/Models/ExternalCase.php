<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\ExternalCaseStatus;
use App\Enums\HousingType;
use Carbon\CarbonInterface;
use Database\Factories\ExternalCaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property CarbonInterface $letter_date
 * @property array<string, mixed> $person_snapshot
 * @property HousingType $housing_type
 * @property Currency|null $currency
 * @property int|null $budget_fund_id
 * @property int|null $budget_governorate_id
 * @property string|null $amount
 * @property Currency|null $rent_currency
 * @property ExternalCaseStatus $status
 * @property CarbonInterface|null $reviewed_at
 * @property CarbonInterface|null $disbursed_at
 * @property CarbonInterface|null $rejected_at
 */
#[Fillable(['external_person_id', 'governorate_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'person_snapshot', 'signatory_name', 'family_size', 'housing_type', 'housing_condition', 'rent_amount', 'rent_currency', 'case_description', 'amount', 'currency', 'status', 'reviewed_at', 'reviewed_by', 'review_note', 'batch_id', 'disbursed_at', 'disbursed_by', 'budget_fund_id', 'budget_governorate_id', 'rejected_at', 'rejected_by', 'rejection_reason', 'created_by', 'updated_by'])]
class ExternalCase extends Model
{
    /** @use HasFactory<ExternalCaseFactory> */
    use HasFactory, SoftDeletes;

    /** A case built without a status is approved in memory too, so the policy sees the same status the column default gives. */
    protected $attributes = ['status' => 'governorate_approved'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'letter_date' => 'date',
            'person_snapshot' => 'array',
            'housing_type' => HousingType::class,
            'rent_currency' => Currency::class,
            'currency' => Currency::class,
            'status' => ExternalCaseStatus::class,
            'rent_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'reviewed_at' => 'datetime',
            'disbursed_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /** Approved and in no batch: the only stage where the case may still be edited (delete takes any status). */
    public function isEditable(): bool
    {
        return $this->status === ExternalCaseStatus::GovernorateApproved && $this->batch_id === null;
    }

    /** @return BelongsTo<ExternalPerson, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(ExternalPerson::class, 'external_person_id');
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /** @return BelongsTo<ExternalCaseBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ExternalCaseBatch::class, 'batch_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function disburser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disbursed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }
}
