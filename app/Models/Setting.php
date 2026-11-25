<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One key/value row of the `settings` table (DATA_MODEL 3.10). The value is JSON, or a data URI for the header image. */
#[Fillable(['key', 'value', 'updated_by'])]
class Setting extends Model {}
