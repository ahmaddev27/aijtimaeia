<?php

namespace App\Services\Import;

use App\Enums\RoleSource;
use InvalidArgumentException;

final class RowMapperFactory
{
    public function for(RoleSource $source): RowMapper
    {
        return match ($source) {
            RoleSource::Main => new MainRowMapper,
            RoleSource::Allowance => new AllowanceRowMapper,
            RoleSource::Leadership => new LeadershipRowMapper,
            default => throw new InvalidArgumentException('مصدر غير مدعوم للاستيراد.'),
        };
    }
}
