<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum ImportRunStatus: string implements HasArabicLabel
{
    case Running = 'running';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Running => 'قيد التنفيذ',
            self::Completed => 'مكتملة',
            self::Failed => 'فشلت',
        };
    }
}
