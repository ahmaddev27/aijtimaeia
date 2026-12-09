<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What a user removed by hand that the import must leave removed (#198). */
enum ImportExclusionKind: string implements HasArabicLabel
{
    case LeadershipFlag = 'leadership';
    case AllowanceFlag = 'allowance';
    case Role = 'role';

    public function label(): string
    {
        return match ($this) {
            self::LeadershipFlag => 'علامة هيئة القيادة',
            self::AllowanceFlag => 'علامة كشف النثرية',
            self::Role => 'دور تنظيمي',
        };
    }
}
