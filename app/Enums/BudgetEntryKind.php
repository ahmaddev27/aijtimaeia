<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What a ledger line is for: the budget of its month, or an extra balance added during the month. */
enum BudgetEntryKind: string implements HasArabicLabel
{
    case Monthly = 'monthly';
    case Extra = 'extra';

    public function label(): string
    {
        return match ($this) {
            self::Monthly => 'مبلغ شهري',
            self::Extra => 'رصيد إضافي',
        };
    }
}
