<?php

namespace App\Models;

use App\Enums\ImportExclusionKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property ImportExclusionKind $kind
 */
#[Fillable(['person_id', 'kind', 'source', 'title_normalized', 'committee_key'])]
class PersonImportExclusion extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'kind' => ImportExclusionKind::class,
        ];
    }
}
