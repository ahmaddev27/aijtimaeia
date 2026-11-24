<?php

namespace App\Models;

use App\Models\Concerns\NormalizesName;
use Database\Factories\OrgTaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'name_normalized', 'is_active'])]
class OrgTask extends Model
{
    /** @use HasFactory<OrgTaskFactory> */
    use HasFactory, NormalizesName;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
