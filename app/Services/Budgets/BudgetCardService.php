<?php

namespace App\Services\Budgets;

use App\Enums\Currency;
use App\Support\MinorUnits;

/**
 * What the approval card says about the budget of the letter's governorate: what is left in each currency and, when the
 * letter's own amount is more than what is left in its currency, a warning. It never blocks the disbursement.
 */
class BudgetCardService
{
    public function __construct(private readonly BudgetReportService $report) {}

    /** Left-to-right isolate (U+2066 and U+2069), so a minus sign and the digits keep their order inside Arabic text. */
    public static function isolated(string $text): string
    {
        return mb_chr(0x2066).$text.mb_chr(0x2069);
    }

    /** @return array{remaining: list<array{currency: string, label: string, remaining: string}>, warning: string|null}|null null when the letter has no governorate */
    public function forCard(?int $governorateId, ?string $amount, ?Currency $currency): ?array
    {
        if ($governorateId === null) {
            return null;
        }

        $remaining = $this->remainingByCurrency($governorateId);

        return [
            'remaining' => array_map(
                fn (Currency $each): array => ['currency' => $each->value, 'label' => $each->label(), 'remaining' => MinorUnits::toDecimal($remaining[$each->value])],
                Currency::cases(),
            ),
            'warning' => $this->warning($amount, $currency, $remaining),
        ];
    }

    /**
     * @param  array<string, int>  $remaining  minor units per currency
     */
    private function warning(?string $amount, ?Currency $currency, array $remaining): ?string
    {
        if ($amount === null || $amount === '' || $currency === null) {
            return null;
        }

        $left = $remaining[$currency->value];

        return MinorUnits::fromDecimal($amount) > $left
            ? (string) __('budgets.card_warning', [
                'amount' => self::isolated(MinorUnits::toDecimal(MinorUnits::fromDecimal($amount)).' '.$currency->label()),
                'remaining' => self::isolated(MinorUnits::toDecimal($left).' '.$currency->label()),
            ])
            : null;
    }

    /** @return array<string, int> every currency, zero when the governorate has no line in it */
    private function remainingByCurrency(int $governorateId): array
    {
        $remaining = array_fill_keys(array_column(Currency::cases(), 'value'), 0);

        foreach ($this->report->lines(new BudgetFilters(governorateId: $governorateId)) as $line) {
            $remaining[$line->currency->value] = $line->remaining();
        }

        return $remaining;
    }
}
