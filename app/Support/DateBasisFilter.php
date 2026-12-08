<?php

namespace App\Support;

use App\Enums\ListDateBasis;
use Illuminate\Database\Eloquent\Builder;

/**
 * Applies a list's period (`Y-m-d` from and to, both inclusive) to the column its basis names.
 *
 * A letter date compares as a date. Any other basis is a UTC instant, so the period runs from 00:00 of the first
 * day to 00:00 of the day after the last one in the business time zone, the same cut the dashboard stats use.
 */
final class DateBasisFilter
{
    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, ListDateBasis $basis, ?string $from, ?string $to): Builder
    {
        $column = $basis->value;

        return $query
            ->when($from !== null, fn (Builder $q) => $q->where($column, '>=', self::lowerBound($basis, (string) $from)))
            ->when($to !== null, fn (Builder $q) => $basis->isInstant()
                ? $q->where($column, '<', BusinessTime::startOfNextDayUtc((string) $to))
                : $q->where($column, '<=', (string) $to));
    }

    private static function lowerBound(ListDateBasis $basis, string $from): string
    {
        return $basis->isInstant() ? BusinessTime::startOfDayUtc($from)->format('Y-m-d H:i:s') : $from;
    }
}
