<?php

namespace App\Services\Budgets;

use App\Services\Export\CellStyle;
use App\Services\Export\TableStyle;

/**
 * The colours of the monthly budget sheet, as in the committee's template: a gold header, a blue monthly column, a
 * peach amounts block, grey number and name columns, orange-red zero amounts and a bold total row. Columns are by
 * position: number, name, spent, monthly, carried, available, extra, remaining. The screen table uses the same palette.
 */
final class BudgetSheetStyle
{
    public const HEADER_FILL = 'FFD966';

    public const HEADER_TEXT = '3F3F3F';

    public const LABEL_FILL = 'F2F2F2';

    public const MONTHLY_FILL = 'DAEEF3';

    public const AMOUNT_FILL = 'FCE4D6';

    public const ZERO_TEXT = 'C65911';

    public const REMAINING_TOTAL_FILL = 'E2EFDA';

    public const REMAINING_TOTAL_TEXT = '375623';

    public const BORDER = 'BFBFBF';

    private const SPENT = 2;

    private const MONTHLY = 3;

    private const CARRIED = 4;

    private const REMAINING = 7;

    public static function make(): TableStyle
    {
        $label = new CellStyle(fill: self::LABEL_FILL);
        $amount = new CellStyle(fill: self::AMOUNT_FILL);
        $white = new CellStyle(fill: 'FFFFFF', bold: true);

        return new TableStyle(
            header: new CellStyle(fill: self::HEADER_FILL, color: self::HEADER_TEXT, bold: true),
            columns: [0 => $label, 1 => $label, self::SPENT => $amount, self::MONTHLY => new CellStyle(fill: self::MONTHLY_FILL), self::CARRIED => $amount, 5 => $amount, 6 => $amount, self::REMAINING => $amount],
            totalDefault: $white,
            totalColumns: [
                self::CARRIED => new CellStyle(fill: self::AMOUNT_FILL, bold: true),
                self::REMAINING => new CellStyle(fill: self::REMAINING_TOTAL_FILL, color: self::REMAINING_TOTAL_TEXT, bold: true),
            ],
            zeroColors: [self::SPENT => self::ZERO_TEXT, self::REMAINING => self::ZERO_TEXT],
            borderColor: self::BORDER,
        );
    }
}
