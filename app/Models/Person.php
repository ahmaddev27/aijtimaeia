<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Enums\PersonSource;
use App\Observers\PersonObserver;
use Carbon\CarbonInterface;
use Database\Factories\PersonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property IdStatus $id_status
 * @property Gender|null $gender
 * @property CarbonInterface|null $birth_date
 * @property MaritalStatus|null $marital_status
 * @property PersonSource $source
 */
#[Fillable(['national_id', 'national_id_raw', 'id_status', 'full_name', 'search_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary', 'phone_secondary', 'governorate_id', 'sector_id', 'region_id', 'org_task_id', 'is_verified', 'is_leadership', 'in_allowance_list', 'source', 'created_by', 'updated_by'])]
#[ObservedBy(PersonObserver::class)]
class Person extends Model
{
    /** @use HasFactory<PersonFactory> */
    use HasFactory, SoftDeletes;

    // Str::plural would infer "people".
    protected $table = 'persons';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'id_status' => IdStatus::class,
            'gender' => Gender::class,
            'marital_status' => MaritalStatus::class,
            'source' => PersonSource::class,
            'birth_date' => 'date',
            'other_names' => 'array',
            'is_verified' => 'boolean',
            'is_leadership' => 'boolean',
            'in_allowance_list' => 'boolean',
        ];
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /** @return BelongsTo<Sector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<OrgTask, $this> */
    public function orgTask(): BelongsTo
    {
        return $this->belongsTo(OrgTask::class, 'org_task_id');
    }

    /** @return HasMany<PersonRole, $this> */
    public function roles(): HasMany
    {
        return $this->hasMany(PersonRole::class);
    }

    /** @return HasMany<CaseStudy, $this> */
    public function caseStudies(): HasMany
    {
        return $this->hasMany(CaseStudy::class);
    }

    /** @return HasMany<SourceRecord, $this> */
    public function sourceRecords(): HasMany
    {
        return $this->hasMany(SourceRecord::class);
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
}
