<?php

namespace App\Models;

use App\Enums\CaseStudySenderType;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\HousingType;
use Carbon\CarbonInterface;
use Database\Factories\CaseStudyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property HousingType|null $housing_type empty on a study that came from the Excel import
 * @property int|null $family_size
 * @property string|null $case_description
 * @property Currency|null $currency
 * @property string|null $amount
 * @property string|null $proposed_amount what the governorate proposed in its letter (#373); never counted anywhere
 * @property Currency|null $proposed_currency
 * @property int|null $budget_fund_id
 * @property int|null $budget_governorate_id
 * @property Currency|null $rent_currency
 * @property CaseStudyStatus $status
 * @property CarbonInterface|null $disbursed_at
 * @property CaseStudySenderType|null $sender_type
 * @property int|null $sender_committee_id
 * @property string|null $sender_name
 * @property int|null $sender_governorate_id the governorate whose letter made this study (#211)
 */
#[Fillable(['person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'person_snapshot', 'governorate_id', 'task_title', 'sender_type', 'sender_committee_id', 'sender_name', 'sender_governorate_id', 'import_id', 'family_size', 'housing_type', 'housing_condition', 'rent_amount', 'rent_currency', 'case_description', 'amount', 'currency', 'proposed_amount', 'proposed_currency', 'status', 'disbursed_at', 'disbursed_by', 'budget_fund_id', 'budget_governorate_id', 'rejected_at', 'rejected_by', 'rejection_reason', 'created_by', 'updated_by', 'created_at'])]
class CaseStudy extends Model
{
    /** @use HasFactory<CaseStudyFactory> */
    use HasFactory, SoftDeletes;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'letter_date' => 'date',
            'person_snapshot' => 'array',
            'housing_type' => HousingType::class,
            'rent_currency' => Currency::class,
            'currency' => Currency::class,
            'proposed_currency' => Currency::class,
            'status' => CaseStudyStatus::class,
            'sender_type' => CaseStudySenderType::class,
            'rent_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'proposed_amount' => 'decimal:2',
            'disbursed_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /** @return BelongsTo<Governorate, $this> */
    public function senderGovernorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class, 'sender_governorate_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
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
