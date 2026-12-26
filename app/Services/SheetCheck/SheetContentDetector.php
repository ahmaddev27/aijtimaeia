<?php

namespace App\Services\SheetCheck;

use App\Support\PhoneNormalizer;

/** Tells the ID, name and serial columns by what their cells hold, with the header as the stronger hint. */
final class SheetContentDetector
{
    private const NAME_LENGTH = 80;

    public function __construct(
        private readonly SheetCellParser $cells,
        private readonly SheetHeaderDetector $headers,
    ) {}

    /**
     * @param  array<int, list<mixed>>  $rows  the sampled rows below the header
     * @param  list<mixed>  $header  cells of the header row, empty without one
     * @param  list<int>  $free  columns that may still be taken
     */
    public function idColumn(array $rows, array $header, array $free, ?SheetProfileColumns $profile = null): ?int
    {
        $ranked = [];
        foreach ($free as $column) {
            if ($this->headers->aboutOtherPerson($header[$column] ?? null)) {
                continue;
            }
            $stats = $this->profile($rows, $column);
            $byHeader = $this->headers->matches('id', $header[$column] ?? null, $profile)
                && $stats['filled'] > 0 && ! $this->readsAsPhones($stats, 0.8);
            if ($byHeader || $this->looksLikeIds($stats)) {
                $ranked[$column] = [(int) $byHeader, $stats['valid']];
            }
        }

        return $this->best($ranked);
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @param  list<mixed>  $header
     * @param  list<int>  $free
     */
    public function nameColumn(array $rows, array $header, array $free, ?SheetProfileColumns $profile = null): ?int
    {
        $profile ??= SheetProfileColumns::payments();
        $pool = [];
        foreach ($free as $column) {
            $score = $this->headers->nameScore($header[$column] ?? null);
            $stats = $this->profile($rows, $column);
            $listed = $score === 2 && $stats['filled'] > 0;
            if ($score >= 0 && ($listed || ($this->looksLikeNames($stats) && ! $this->headedOtherwise($header[$column] ?? null, $profile)))) {
                $pool[$column] = [$score, $stats];
            }
        }
        if ($pool === []) {
            return null;
        }

        return $this->best($this->rankNames($pool));
    }

    /**
     * @param  array<int, list<mixed>>  $rows  rows that hold a person
     * @param  list<mixed>  $header
     * @param  list<int>  $free
     */
    public function serialColumn(array $rows, array $header, array $free, ?SheetProfileColumns $profile = null): ?int
    {
        $ranked = [];
        foreach ($free as $column) {
            $numbers = $this->wholeNumbers($rows, $column);
            // A sheet sorted after numbering no longer counts up, so its header is enough.
            $byHeader = $numbers !== [] && $this->headers->matches('serial', $header[$column] ?? null, $profile);
            $countsUp = $this->countsUp($numbers);
            if ($byHeader || $countsUp) {
                $ranked[$column] = [(int) $byHeader, (int) $countsUp];
            }
        }

        return $this->best($ranked);
    }

    /**
     * A side table fills far fewer rows than the list itself, so it is dropped before the ranking.
     *
     * @param  array<int, array{int, array{filled: int, nameLike: int, long: int}}>  $pool  column => header score and profile
     * @return array<int, list<int|float>>
     */
    private function rankNames(array $pool): array
    {
        $largest = max(array_map(fn (array $entry): int => $entry[1]['filled'], $pool));
        $ranked = [];
        foreach ($pool as $column => [$score, $profile]) {
            if (2 * $profile['filled'] >= $largest) {
                $ranked[$column] = [$score, $profile['nameLike'], $profile['long'] / max(1, $profile['nameLike'])];
            }
        }

        return $ranked;
    }

    /**
     * The column with the highest scores, compared one after the other; the leftmost wins a tie.
     *
     * @param  array<int, list<int|float>>  $ranked
     */
    private function best(array $ranked): ?int
    {
        $winner = null;
        foreach ($ranked as $column => $scores) {
            if ($winner === null || $scores > $ranked[$winner]) {
                $winner = $column;
            }
        }

        return $winner;
    }

    private function headedOtherwise(mixed $header, SheetProfileColumns $profile): bool
    {
        foreach (['serial', ...array_diff($profile->roles(), ['name'])] as $role) {
            if ($this->headers->matches($role, $header, $profile)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @return array{filled: int, nine: int, valid: int, short: int, phone: int, nameLike: int, distinct: int, long: int}
     */
    private function profile(array $rows, int $column): array
    {
        $profile = ['filled' => 0, 'nine' => 0, 'valid' => 0, 'short' => 0, 'phone' => 0, 'nameLike' => 0, 'distinct' => 0, 'long' => 0];
        $names = [];
        foreach ($rows as $cells) {
            $cell = $cells[$column] ?? null;
            if ($this->cells->blank($cell)) {
                continue;
            }
            $profile['filled']++;
            $profile['phone'] += (int) (PhoneNormalizer::normalize($cell) !== null);
            $state = $this->cells->id($cell)['state'];
            $profile['nine'] += (int) in_array($state, [SheetRow::ID_VALID, SheetRow::ID_BAD_CHECK], true);
            $profile['valid'] += (int) ($state === SheetRow::ID_VALID);
            $profile['short'] += (int) ($state === SheetRow::ID_PADDED);
            $words = $this->nameWords($cell);
            if ($words !== []) {
                $profile['nameLike']++;
                $profile['long'] += (int) (count($words) >= 3);
                $names[implode(' ', $words)] = true;
            }
        }
        $profile['distinct'] = count($names);

        return $profile;
    }

    /** @return list<string> the words of a cell that reads as a full name, else nothing */
    private function nameWords(mixed $cell): array
    {
        $name = is_string($cell) ? (string) $this->cells->name($cell) : '';
        if (mb_strlen($name) > self::NAME_LENGTH || preg_match('/^[\p{L}\p{M}\s.\'()\-]+$/u', $name) !== 1) {
            return [];
        }
        $words = explode(' ', $name);

        return count($words) >= 2 && count($words) <= 10 ? $words : [];
    }

    /** @param  array{filled: int, nine: int, valid: int, short: int, phone: int}  $profile */
    private function looksLikeIds(array $profile): bool
    {
        $numbers = $profile['nine'] + $profile['short'];
        $fitting = $profile['valid'] + $profile['short'];

        return $numbers > 0
            && $numbers >= 0.6 * $profile['filled']
            && $fitting >= 0.7 * $numbers
            && ! $this->readsAsPhones($profile, 0.5);
    }

    /**
     * Nine digits that start with 5 read as a mobile number without its zero, but when their check digits fit they are IDs.
     *
     * @param  array{filled: int, valid: int, phone: int}  $profile
     */
    private function readsAsPhones(array $profile, float $share): bool
    {
        return $profile['phone'] >= $share * $profile['filled'] && $profile['valid'] < 0.7 * $profile['filled'];
    }

    /**
     * Few distinct values mean a place or an organisation, not people.
     *
     * @param  array{filled: int, nameLike: int, distinct: int}  $profile
     */
    private function looksLikeNames(array $profile): bool
    {
        return $profile['nameLike'] > 0
            && $profile['nameLike'] >= 0.6 * $profile['filled']
            && $profile['distinct'] >= 0.5 * $profile['nameLike'];
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @return list<int> the numbers of the column, none when too many filled cells hold something else
     */
    private function wholeNumbers(array $rows, int $column): array
    {
        $filled = 0;
        $numbers = [];
        foreach ($rows as $cells) {
            $text = $this->cells->text($cells[$column] ?? null);
            if ($text !== null) {
                $filled++;
                preg_match('/^\d{1,6}$/', $text) === 1 && $numbers[] = (int) $text;
            }
        }

        return count($numbers) < 0.8 * $filled ? [] : $numbers;
    }

    /** @param  list<int>  $numbers */
    private function countsUp(array $numbers): bool
    {
        if (count($numbers) < 2) {
            return false;
        }
        $steps = 0;
        for ($i = 1; $i < count($numbers); $i++) {
            $steps += (int) ($numbers[$i] - $numbers[$i - 1] === 1);
        }

        return $steps >= 0.8 * (count($numbers) - 1);
    }
}
