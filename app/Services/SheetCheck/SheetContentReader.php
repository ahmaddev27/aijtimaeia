<?php

namespace App\Services\SheetCheck;

use App\Support\PhoneNormalizer;

/**
 * Counts what the cells of a column look like, and says what that makes of the column.
 *
 * @phpstan-type ColumnStats array{filled: int, lettered: int, nine: int, valid: int, short: int, phone: int, nameLike: int, distinct: int, long: int}
 */
final class SheetContentReader
{
    private const NAME_LENGTH = 80;

    public function __construct(private readonly SheetCellParser $cells) {}

    /**
     * @param  array<int, list<mixed>>  $rows
     * @param  bool  $list  in a saved list «الشهيد/» before a name is no part of it, and «-» says that there is nothing
     * @return ColumnStats
     */
    public function read(array $rows, int $column, bool $list = false): array
    {
        $stats = ['filled' => 0, 'lettered' => 0, 'nine' => 0, 'valid' => 0, 'short' => 0, 'phone' => 0, 'nameLike' => 0, 'distinct' => 0, 'long' => 0];
        $names = [];
        foreach ($rows as $cells) {
            $cell = $cells[$column] ?? null;
            if ($this->cells->blank($cell) || ($list && $this->saysNothing($cell))) {
                continue;
            }
            $stats['filled']++;
            $stats['lettered'] += (int) ($this->cells->name($cell) !== null);
            $stats['phone'] += (int) (PhoneNormalizer::normalize($cell) !== null);
            $state = $this->cells->id($cell)['state'];
            $stats['nine'] += (int) in_array($state, [SheetRow::ID_VALID, SheetRow::ID_BAD_CHECK], true);
            $stats['valid'] += (int) ($state === SheetRow::ID_VALID);
            $stats['short'] += (int) ($state === SheetRow::ID_PADDED);
            $words = $this->nameWords($cell, $list);
            if ($words !== []) {
                $stats['nameLike']++;
                $stats['long'] += (int) (count($words) >= 3);
                $names[implode(' ', $words)] = true;
            }
        }
        $stats['distinct'] = count($names);

        return $stats;
    }

    /** @param  ColumnStats  $stats */
    public function looksLikeIds(array $stats): bool
    {
        $numbers = $stats['nine'] + $stats['short'];
        $fitting = $stats['valid'] + $stats['short'];

        return $numbers > 0
            && $numbers >= 0.6 * $stats['filled']
            && $fitting >= 0.7 * $numbers
            && ! $this->readsAsPhones($stats, 0.5);
    }

    /**
     * Nine digits that start with 5 read as a mobile number without its zero, but when their check digits fit they are IDs.
     *
     * @param  ColumnStats  $stats
     */
    public function readsAsPhones(array $stats, float $share): bool
    {
        return $stats['phone'] >= $share * $stats['filled'] && $stats['valid'] < 0.7 * $stats['filled'];
    }

    /**
     * Few distinct values mean a place or an organisation, not people.
     *
     * @param  ColumnStats  $stats
     */
    public function looksLikeNames(array $stats): bool
    {
        return $this->holdsNames($stats) && $stats['distinct'] >= 0.5 * $stats['nameLike'];
    }

    /** @param  ColumnStats  $stats */
    public function holdsNames(array $stats): bool
    {
        return $stats['nameLike'] > 0 && $stats['nameLike'] >= 0.6 * $stats['filled'];
    }

    /**
     * Words of any kind, for a column whose header already says whose names they are: «سامر/ والده» is one of them.
     *
     * @param  ColumnStats  $stats
     */
    public function holdsText(array $stats): bool
    {
        return $stats['lettered'] > 0 && $stats['lettered'] >= 0.6 * $stats['filled'];
    }

    /** @param  ColumnStats  $stats */
    public function holdsNumbers(array $stats): bool
    {
        return $stats['lettered'] < 0.6 * $stats['filled'];
    }

    private function saysNothing(mixed $cell): bool
    {
        return preg_match('/[\p{L}\p{N}]/u', (string) $this->cells->text($cell)) !== 1;
    }

    /** @return list<string> the words of a cell that reads as a full name, else nothing */
    private function nameWords(mixed $cell, bool $list): array
    {
        if (! is_string($cell)) {
            return [];
        }
        $name = (string) ($list ? $this->cells->listName($cell) : $this->cells->name($cell));
        if (mb_strlen($name) > self::NAME_LENGTH || preg_match('/^[\p{L}\p{M}\s.\'()\-]+$/u', $name) !== 1) {
            return [];
        }
        $words = explode(' ', $name);

        return count($words) >= 2 && count($words) <= 10 ? $words : [];
    }
}
