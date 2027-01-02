<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\HousingStatus;
use App\Enums\InfoSource;
use App\Enums\MaritalStatus;
use App\Enums\MartyrLinkStatus;
use App\Enums\MartyrRank;
use App\Enums\MartyrRelativeKind;
use App\Enums\SalaryCurrency;
use App\Observers\MartyrObserver;
use Carbon\CarbonInterface;
use Database\Factories\MartyrFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The record of a martyr (apart from the structure: `persons` is never read or written for it).
 *
 * @property int $id
 * @property string|null $national_id kept as the file gave it, a failing check digit included
 * @property string $full_name
 * @property string $search_name
 * @property CarbonInterface|null $birth_date
 * @property CarbonInterface|null $martyrdom_date
 * @property Gender|null $gender
 * @property MaritalStatus|null $marital_status
 * @property bool|null $is_employed
 * @property string|null $employer
 * @property string|null $job_title
 * @property string|null $salary
 * @property SalaryCurrency|null $salary_currency
 * @property int|null $governorate_id
 * @property MartyrRank|null $rank
 * @property string|null $rank_other
 * @property string|null $org_area
 * @property string|null $agent_name
 * @property string|null $agent_relation
 * @property string|null $agent_national_id
 * @property string|null $agent_phone
 * @property string|null $agent_phone_alt
 * @property HousingStatus|null $housing_status
 * @property string|null $address
 * @property int|null $before_governorate_id
 * @property string|null $before_area
 * @property int|null $family_governorate_id
 * @property string|null $family_area
 * @property InfoSource|null $info_source
 * @property string|null $import_note
 * @property MartyrLinkStatus $link_status
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'national_id', 'full_name', 'search_name', 'birth_date', 'martyrdom_date', 'gender', 'marital_status', 'is_employed',
    'employer', 'job_title', 'salary', 'salary_currency', 'governorate_id', 'rank', 'rank_other', 'org_area',
    'agent_name', 'agent_relation', 'agent_national_id', 'agent_phone', 'agent_phone_alt', 'housing_status', 'address',
    'before_governorate_id', 'before_area', 'family_governorate_id', 'family_area', 'info_source', 'import_note',
    'link_status', 'created_by', 'updated_by',
])]
#[ObservedBy(MartyrObserver::class)]
class Martyr extends Model
{
    /** @use HasFactory<MartyrFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = ['link_status' => 'open'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'birth_date' => 'date', 'martyrdom_date' => 'date', 'is_employed' => 'boolean', 'salary' => 'decimal:2',
            'gender' => Gender::class, 'marital_status' => MaritalStatus::class, 'salary_currency' => SalaryCurrency::class,
            'rank' => MartyrRank::class, 'housing_status' => HousingStatus::class, 'info_source' => InfoSource::class,
            'link_status' => MartyrLinkStatus::class,
        ];
    }

    /** @return HasMany<MartyrRelative, $this> */
    public function relatives(): HasMany
    {
        return $this->hasMany(MartyrRelative::class)->orderBy('kind')->orderBy('position');
    }

    /** @return HasMany<MartyrRelative, $this> */
    public function spouses(): HasMany
    {
        return $this->hasMany(MartyrRelative::class)->where('kind', MartyrRelativeKind::Spouse)->orderBy('position');
    }

    /** @return HasMany<MartyrRelative, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(MartyrRelative::class)->where('kind', MartyrRelativeKind::Child)->orderBy('position');
    }

    /** @return HasOne<MartyrUpdate, $this> the one update a family may send */
    public function familyUpdate(): HasOne
    {
        return $this->hasOne(MartyrUpdate::class);
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /** @return BelongsTo<Governorate, $this> */
    public function beforeGovernorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class, 'before_governorate_id');
    }

    /** @return BelongsTo<Governorate, $this> */
    public function familyGovernorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class, 'family_governorate_id');
    }
}
