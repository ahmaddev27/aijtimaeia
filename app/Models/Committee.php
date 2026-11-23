<?php

namespace App\Models;

use App\Models\Concerns\NormalizesName;
use Database\Factories\CommitteeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'name_normalized', 'is_active'])]
class Committee extends Model
{
    /** @use HasFactory<CommitteeFactory> */
    use HasFactory, NormalizesName;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
