<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use Carbon\CarbonInterface;
use Database\Factories\ExternalPersonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person outside the organisational structure. It has no relation to Person on purpose: the two registries are
 * separate tables, and no key or query joins them.
 *
 * @property IdStatus $id_status
 * @property Gender|null $gender
 * @property CarbonInterface|null $birth_date
 * @property MaritalStatus|null $marital_status
 */
#[Fillable(['national_id', 'id_status', 'full_name', 'search_name', 'gender', 'birth_date', 'marital_status', 'phone', 'governorate_id', 'address', 'created_by', 'updated_by'])]
class ExternalPerson extends Model
{
    /** @use HasFactory<ExternalPersonFactory> */
    use HasFactory, SoftDeletes;

    // Str::plural would infer "external_people".
    protected $table = 'external_persons';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'id_status' => IdStatus::class,
            'gender' => Gender::class,
            'marital_status' => MaritalStatus::class,
            'birth_date' => 'date',
        ];
    }

    /** @return BelongsTo<Governorate, $this> */
    public function governorate(): BelongsTo
    {
        return $this->belongsTo(Governorate::class);
    }

    /** @return HasMany<ExternalCase, $this> */
    public function cases(): HasMany
    {
        return $this->hasMany(ExternalCase::class);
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
