<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Enums\MemberRequestSource;
use App\Enums\MemberRequestStatus;
use App\Observers\MemberRequestObserver;
use Carbon\Carbon;
use Database\Factories\MemberRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a structure member typed in the public form. It holds no national id: the member is `person_id`.
 *
 * @property int $id
 * @property int $governorate_id
 * @property int $person_id
 * @property int|null $active_person_id
 * @property int|null $ticket_id empty for a case the governorate added itself (#263)
 * @property MemberRequestSource $source
 * @property MemberRequestStatus $status
 * @property int|null $letter_id the letter that carries it to the committee; a request is in at most one
 * @property int|null $case_study_id the pending study made from it when its letter was sent (#211)
 * @property Gender $gender
 * @property Carbon|null $birth_date
 * @property MaritalStatus $marital_status
 * @property HousingType $housing_type
 * @property Currency|null $rent_currency
 * @property Carbon|null $reviewed_at
 */
#[Fillable([
    'governorate_id', 'person_id', 'active_person_id', 'ticket_id', 'status', 'source',
    'full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary',
    'task_title', 'family_size', 'housing_type', 'housing_condition', 'rent_amount', 'rent_currency', 'case_description',
    'reviewed_by', 'reviewed_at', 'rejection_reason', 'letter_id', 'case_study_id', 'processed_at',
])]
#[ObservedBy(MemberRequestObserver::class)]
class MemberRequest extends Model
{
    /** @use HasFactory<MemberRequestFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => MemberRequestStatus::class,
            'source' => MemberRequestSource::class,
            'gender' => Gender::class,
            'marital_status' => MaritalStatus::class,
            'housing_type' => HousingType::class,
            'rent_currency' => Currency::class,
            'birth_date' => 'date',
            'family_size' => 'integer',
            'reviewed_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<GovernorateLetter, $this> */
    public function letter(): BelongsTo
    {
        return $this->belongsTo(GovernorateLetter::class, 'letter_id');
    }

    /** @return BelongsTo<CaseStudy, $this> */
    public function caseStudy(): BelongsTo
    {
        return $this->belongsTo(CaseStudy::class);
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }
}
