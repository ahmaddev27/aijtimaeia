<?php

namespace App\Models;

use App\Enums\RoleSource;
use Database\Factories\PersonRoleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property RoleSource $source
 */
#[Fillable(['person_id', 'source', 'title', 'title_normalized', 'org_task_id', 'committee_id'])]
class PersonRole extends Model
{
    /** @use HasFactory<PersonRoleFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'source' => RoleSource::class,
        ];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<OrgTask, $this> */
    public function orgTask(): BelongsTo
    {
        return $this->belongsTo(OrgTask::class, 'org_task_id');
    }

    /** @return BelongsTo<Committee, $this> */
    public function committee(): BelongsTo
    {
        return $this->belongsTo(Committee::class);
    }
}
