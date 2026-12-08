<?php

namespace App\Services\Budgets;

use App\Enums\Currency;
use App\Support\MinorUnits;

/**
 * Puts the three grouped sums together: what was allocated, what the case studies spent and what the humanitarian
 * cases spent. Pure arithmetic on whole minor units, one line per governorate and currency; two currencies are never
 * added, so a total is always the total of one currency.
 *
 * @phpstan-type Group array{governorate_id: int, currency: string, total: string}
 */
class BudgetCalculator
{
    /**
     * @param  list<Group>  $allocated
     * @param  list<Group>  $studies
     * @param  list<Group>  $external
     * @return list<BudgetLine> ordered by governorate id, then by currency in the enum's order
     */
    public function lines(array $allocated, array $studies, array $external): array
    {
        $figures = [];
        foreach (['allocated' => $allocated, 'studies' => $studies, 'external' => $external] as $kind => $groups) {
            foreach ($groups as $group) {
                $key = $group['governorate_id'].'|'.$group['currency'];
                $figures[$key] ??= ['governorate_id' => $group['governorate_id'], 'currency' => $group['currency'], 'allocated' => 0, 'studies' => 0, 'external' => 0];
                $figures[$key][$kind] += MinorUnits::fromDecimal($group['total']);
            }
        }

        $lines = array_map(fn (array $figure): BudgetLine => new BudgetLine(
            $figure['governorate_id'], Currency::from($figure['currency']), $figure['allocated'], $figure['studies'], $figure['external'],
        ), array_values($figures));

        usort($lines, fn (BudgetLine $a, BudgetLine $b): int => [$a->governorateId, $this->rank($a->currency)] <=> [$b->governorateId, $this->rank($b->currency)]);

        return $lines;
    }

    /**
     * One total line for every currency that has a line, in the enum's order.
     *
     * @param  list<BudgetLine>  $lines
     * @return list<BudgetLine>
     */
    public function totals(array $lines): array
    {
        $used = array_map(fn (BudgetLine $line): Currency => $line->currency, $lines);
        $present = array_filter(Currency::cases(), fn (Currency $currency): bool => in_array($currency, $used, true));

        return array_values(array_map(function (Currency $currency) use ($lines): BudgetLine {
            $own = array_filter($lines, fn (BudgetLine $line): bool => $line->currency === $currency);

            return new BudgetLine(
                null,
                $currency,
                array_sum(array_map(fn (BudgetLine $line): int => $line->allocated, $own)),
                array_sum(array_map(fn (BudgetLine $line): int => $line->studies, $own)),
                array_sum(array_map(fn (BudgetLine $line): int => $line->external, $own)),
            );
        }, $present));
    }

    private function rank(Currency $currency): int
    {
        return (int) array_search($currency, Currency::cases(), true);
    }
}
