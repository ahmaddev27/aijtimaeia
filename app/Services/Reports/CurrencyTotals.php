<?php

namespace App\Services\Reports;

use App\Enums\Currency;

/**
 * Counts and sums studies per currency. Amounts are added as integer minor units (decimal(12,2) cents), so there is
 * no float drift, and the two currencies are separate buckets that nothing ever adds together. Studies that are not
 * disbursed have no amount and no currency: they count in `count()` and add nothing to any bucket.
 */
final class CurrencyTotals
{
    /** @var array<string, array{count: int, minor: int}> */
    private array $buckets = [];

    private int $withoutCurrency = 0;

    public function __construct()
    {
        foreach (Currency::cases() as $currency) {
            $this->buckets[$currency->value] = ['count' => 0, 'minor' => 0];
        }
    }

    /** @param  string|null  $amount  a decimal with up to two digits, as MySQL returns SUM(amount); null for studies without one */
    public function add(?string $currency, int $count, ?string $amount): void
    {
        if ($currency === null) {
            $this->withoutCurrency += $count;

            return;
        }

        $this->buckets[$currency]['count'] += $count;
        $this->buckets[$currency]['minor'] += self::toMinor((string) $amount);
    }

    /**
     * Totals of each key of `$keyOf`, in the order the keys first appear.
     *
     * @param  list<array<string, mixed>>  $groups  each with `currency` (null without an amount), `count` and `total`
     * @param  callable(array<string, mixed>): (int|string)  $keyOf
     * @return array<int|string, self>
     */
    public static function by(array $groups, callable $keyOf): array
    {
        $totals = [];

        foreach ($groups as $group) {
            $key = $keyOf($group);
            $totals[$key] ??= new self;
            $totals[$key]->add($group['currency'], $group['count'], $group['total']);
        }

        return $totals;
    }

    public function count(): int
    {
        return array_sum(array_column($this->buckets, 'count')) + $this->withoutCurrency;
    }

    /**
     * One entry for every currency, a zero one included, in the order of the enum.
     *
     * @return list<array{currency: string, label: string, count: int, total: string}>
     */
    public function rows(): array
    {
        return array_map(fn (Currency $currency): array => [
            'currency' => $currency->value,
            'label' => $currency->label(),
            'count' => $this->buckets[$currency->value]['count'],
            'total' => self::format($this->buckets[$currency->value]['minor']),
        ], Currency::cases());
    }

    private static function toMinor(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private static function format(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }
}
