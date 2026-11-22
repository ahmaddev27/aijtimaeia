<?php

namespace App\Services\Import;

use App\Enums\RoleSource;

/** The committee of this file sits in a column with no title; the layout already resolved it by content. */
final class AllowanceRowMapper extends RowMapper
{
    public function source(): RoleSource
    {
        return RoleSource::Allowance;
    }
}
