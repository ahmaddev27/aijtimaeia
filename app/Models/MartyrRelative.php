<?php

namespace App\Models;

use App\Enums\Gender;
use App\Enums\HealthStatus;
use App\Enums\MartyrRelativeKind;
use Carbon\CarbonInterface;
use Database\Factories\MartyrRelativeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A spouse or a child of a martyr, in the order the form gave them.
 *
 * @property int $martyr_id
 * @property MartyrRelativeKind $kind
 * @property int $position
 * @property string $full_name
 * @property string|null $national_id
 * @property Gender|null $gender
 * @property CarbonInterface|null $birth_date
 * @property HealthStatus|null $health_status
 * @property bool|null $is_alive
 */
#[Fillable(['martyr_id', 'kind', 'position', 'full_name', 'national_id', 'gender', 'birth_date', 'health_status', 'is_alive'])]
class MartyrRelative extends Model
{
    /** @use HasFactory<MartyrRelativeFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => MartyrRelativeKind::class, 'gender' => Gender::class, 'birth_date' => 'date',
            'health_status' => HealthStatus::class, 'is_alive' => 'boolean', 'position' => 'integer',
        ];
    }
}
