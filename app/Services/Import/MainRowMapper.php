<?php

namespace App\Services\Import;

use App\Enums\RoleSource;

final class MainRowMapper extends RowMapper
{
    public function source(): RoleSource
    {
        return RoleSource::Main;
    }
}
