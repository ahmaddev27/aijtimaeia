<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetNameRelation;

/**
 * The pure name rules of the check. Every key has already been through ArabicNormalizer::forSearch.
 * A wrong tie here hurts a family, so every relation but «exact» needs two or more equal words.
 */
final class SheetNameMatcher
{
    /** Stripped in this order from the start of a word, each only while two letters stay. */
    private const PREFIXES = ['ابو', 'عبد', 'ال'];

    /** @var array<string, string> a word => its canonical form; words repeat heavily in a registry */
    private array $canonical = [];

    /** The key without spaces: two names are «the same» when these are equal. */
    public static function solid(string $key): string
    {
        return str_replace(' ', '', $key);
    }

    /** @return list<string> the canonical words of a key */
    public function words(string $key): array
    {
        $words = [];
        foreach (explode(' ', $key) as $word) {
            if ($word !== '') {
                $words[] = $this->canonical[$word] ??= self::canon($word);
            }
        }

        return $words;
    }

    /** The first relation that holds between a name of the sheet and a known name. */
    public function relation(string $sheetKey, string $knownKey): ?SheetNameRelation
    {
        if ($sheetKey === '' || $knownKey === '') {
            return null;
        }

        return self::solid($sheetKey) === self::solid($knownKey)
            ? SheetNameRelation::Exact
            : $this->relationOfWords($this->words($sheetKey), $this->words($knownKey));
    }

    /** The closest relation between a name and any of several known names. */
    public function closest(string $sheetKey, string ...$knownKeys): ?SheetNameRelation
    {
        $closest = null;
        foreach ($knownKeys as $known) {
            $relation = $this->relation($sheetKey, $known);
            if ($relation !== null && ($closest === null || $relation->rank() < $closest->rank())) {
                $closest = $relation;
            }
        }

        return $closest;
    }

    /**
     * Relations 2 to 5, on words that are already canonical.
     *
     * @param  list<string>  $sheet
     * @param  list<string>  $known
     */
    public function relationOfWords(array $sheet, array $known): ?SheetNameRelation
    {
        [$sheetLeft, $knownLeft] = self::leftovers($sheet, $known);
        $equal = count($sheet) - count($sheetLeft);
        if ($equal < 2) {
            return null;
        }

        return match (true) {
            $sheetLeft === [] && $knownLeft === [] => SheetNameRelation::SameWords,
            $this->oneMisspelt($sheet, $known) => SheetNameRelation::Spelling,
            $this->contained($sheetLeft, $knownLeft, count($sheet), count($known)) => SheetNameRelation::Contained,
            $sheet[0] === $known[0] && $sheet[count($sheet) - 1] === $known[count($known) - 1] => SheetNameRelation::FirstLast,
            default => null,
        };
    }

    /**
     * Whether two names that relate this way read as one person's: their words stand in one order, or the family name
     * was put first. A son named after his grandfather has exactly his father's words in another order; another first
     * word may mean a brother or the father, and only the outer words in common a cousin.
     *
     * @param  list<string>  $one  canonical words
     * @param  list<string>  $other  canonical words
     */
    public function ownWords(?SheetNameRelation $relation, array $one, array $other): bool
    {
        return match ($relation) {
            SheetNameRelation::Exact => true,
            SheetNameRelation::SameWords => $one === $other || $one === self::familyFirst($other) || $other === self::familyFirst($one),
            SheetNameRelation::Spelling => $one[0] === $other[0],
            SheetNameRelation::Contained => $one[0] === $other[0] && $this->sameOrder($one, $other),
            default => false,
        };
    }

    /** Whether no letter had to change between two names: one holds every word of the other. */
    public function sameLetters(string $one, string $other): bool
    {
        [$oneLeft, $otherLeft] = self::leftovers($this->words($one), $this->words($other));

        return $oneLeft === [] || $otherLeft === [] || self::solid($one) === self::solid($other);
    }

    /**
     * Whether one name is the other with a name or more left out of its middle. The words are taken as written: «ابو»
     * or «ال» may be all that tells two families apart.
     */
    public function shortens(string $one, string $other): bool
    {
        $a = explode(' ', $one);
        $b = explode(' ', $other);

        return count($a) !== count($b)
            && min(count($a), count($b)) >= 3
            && $a[0] === $b[0]
            && end($a) === end($b)
            && self::inOrder($a, $b, fn (string $x, string $y): bool => $x === $y);
    }

    /** Weaker than every relation: only ever used to ask about a person who was paid. */
    public function similar(string $sheetKey, string $knownKey): bool
    {
        $sheet = $this->words($sheetKey);
        $known = $this->words($knownKey);
        $equal = count($sheet) - count(self::leftovers($sheet, $known)[0]);

        return $equal >= 3 || ($equal === 2 && $sheet[count($sheet) - 1] === $known[count($known) - 1]);
    }

    /** Both of three letters or more, and one insert, delete, change or swap of neighbours apart. */
    public function alike(string $one, string $other): bool
    {
        $a = mb_str_split($one);
        $b = mb_str_split($other);
        if (count($a) < 3 || count($b) < 3 || abs(count($a) - count($b)) > 1) {
            return false;
        }

        return count($a) === count($b) ? self::oneChangeOrSwap($a, $b) : self::oneLetterMore($a, $b);
    }

    /**
     * The same number of words, all equal by position but one, and that one alike.
     *
     * @param  list<string>  $sheet
     * @param  list<string>  $known
     */
    private function oneMisspelt(array $sheet, array $known): bool
    {
        if (count($sheet) !== count($known)) {
            return false;
        }

        $different = array_keys(array_diff_assoc($sheet, $known));

        return count($different) === 1 && $this->alike($sheet[$different[0]], $known[$different[0]]);
    }

    /**
     * Every word of the shorter name has its own equal word in the longer one, in any order; one of them may be only
     * alike when the shorter name has three words or more.
     *
     * @param  list<string>  $sheetLeft  the words of the sheet's name without an equal one
     * @param  list<string>  $knownLeft  the words of the known name without an equal one
     */
    private function contained(array $sheetLeft, array $knownLeft, int $sheetCount, int $knownCount): bool
    {
        [$shortLeft, $longLeft] = $sheetCount <= $knownCount ? [$sheetLeft, $knownLeft] : [$knownLeft, $sheetLeft];
        if ($shortLeft === []) {
            return true;
        }

        if (count($shortLeft) > 1 || min($sheetCount, $knownCount) < 3) {
            return false;
        }

        foreach ($longLeft as $word) {
            if ($this->alike($shortLeft[0], $word)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Only a word without an equal one may be a slip of the pen: «محمد» and «احمد» are alike, and two names that hold
     * both of them the other way round are two relatives.
     *
     * @param  list<string>  $one
     * @param  list<string>  $other
     */
    private function sameOrder(array $one, array $other): bool
    {
        [$short, $long] = self::byLength($one, $other);
        [$shortLeft, $longLeft] = self::leftovers($short, $long);

        $same = fn (string $a, string $b): bool => $a === $b
            || (in_array($a, $shortLeft, true) && in_array($b, $longLeft, true) && $this->alike($a, $b));

        return self::inOrder($short, $long, $same);
    }

    /**
     * Whether the words of the shorter name stand in the longer one in the same order.
     *
     * @param  list<string>  $one
     * @param  list<string>  $other
     * @param  callable(string, string): bool  $same  asked with a word of the shorter name first
     */
    private static function inOrder(array $one, array $other, callable $same): bool
    {
        [$short, $long] = self::byLength($one, $other);
        $found = 0;
        foreach ($long as $word) {
            $found += (int) (isset($short[$found]) && $same($short[$found], $word));
        }

        return $found === count($short);
    }

    /**
     * @param  list<string>  $one
     * @param  list<string>  $other
     * @return array{list<string>, list<string>} the shorter one first
     */
    private static function byLength(array $one, array $other): array
    {
        return count($one) <= count($other) ? [$one, $other] : [$other, $one];
    }

    /**
     * @param  list<string>  $words
     * @return list<string>
     */
    private static function familyFirst(array $words): array
    {
        $family = array_pop($words);

        return $family === null ? [] : [$family, ...$words];
    }

    /**
     * The words of each name that find no equal word of their own in the other.
     *
     * @param  list<string>  $first
     * @param  list<string>  $second
     * @return array{list<string>, list<string>}
     */
    private static function leftovers(array $first, array $second): array
    {
        $left = [];
        foreach ($first as $word) {
            $at = array_search($word, $second, true);
            if ($at === false) {
                $left[] = $word;
            } else {
                unset($second[$at]);
            }
        }

        return [$left, array_values($second)];
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b  as long as $a
     */
    private static function oneChangeOrSwap(array $a, array $b): bool
    {
        $different = array_keys(array_diff_assoc($a, $b));
        if (count($different) !== 2) {
            return count($different) === 1;
        }

        [$i, $j] = $different;

        return $j === $i + 1 && $a[$i] === $b[$j] && $a[$j] === $b[$i];
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b  one letter longer or shorter than $a
     */
    private static function oneLetterMore(array $a, array $b): bool
    {
        [$short, $long] = count($a) < count($b) ? [$a, $b] : [$b, $a];
        $i = 0;
        while ($i < count($short) && $short[$i] === $long[$i]) {
            $i++;
        }

        return array_slice($short, $i) === array_slice($long, $i + 1);
    }

    private static function canon(string $word): string
    {
        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($word, $prefix) && mb_strlen($word) - mb_strlen($prefix) >= 2) {
                $word = mb_substr($word, mb_strlen($prefix));
            }
        }

        return $word;
    }
}
