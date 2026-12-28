<?php

namespace App\Services\CaseStudies;

use App\Models\Person;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Support\ArabicNormalizer;

/**
 * Decides which candidates read as the typed name and in what order. Distances are measured on normalised words, so
 * hamza, «ة» and «ى» never count. Pure: no query and nothing logged.
 */
final class CloseNameRankingRules
{
    private const RESULT_LIMIT = 8;

    private const MAX_LETTERS_APART = 2;

    public function __construct(private readonly SheetNameMatcher $matcher) {}

    /** Two whole words of two letters or more: less than that matches half the registry. */
    public function searchable(string $typed): bool
    {
        $words = array_filter(explode(' ', $typed), fn (string $word): bool => mb_strlen($word) >= 2);

        return count($words) >= 2;
    }

    /**
     * @param  string  $typed  already normalised
     * @param  iterable<Person>  $candidates
     * @return list<array{person: Person, same: bool}> the closest first
     */
    public function closest(string $typed, iterable $candidates): array
    {
        $ranked = [];
        foreach ($candidates as $person) {
            $distance = $this->distanceToPerson($typed, $person);
            if ($distance !== null) {
                $ranked[] = ['person' => $person, 'distance' => $distance];
            }
        }

        usort($ranked, fn (array $a, array $b): int => [$a['distance'], $a['person']->getKey()] <=> [$b['distance'], $b['person']->getKey()]);

        return array_map(
            fn (array $row): array => ['person' => $row['person'], 'same' => $row['distance'] === 0],
            array_slice($ranked, 0, self::RESULT_LIMIT),
        );
    }

    /** The best distance over the approved name and the other spellings of the person. */
    private function distanceToPerson(string $typed, Person $person): ?int
    {
        $names = [(string) $person->search_name, ...array_map(ArabicNormalizer::forSearch(...), $person->other_names ?? [])];
        $distances = array_filter(
            array_map(fn (string $name): ?int => $this->distance($typed, $name), $names),
            fn (?int $distance): bool => $distance !== null,
        );

        return $distances === [] ? null : min($distances);
    }

    /** 0 is the same name; null is not a close one. */
    private function distance(string $typed, string $known): ?int
    {
        $one = SheetNameMatcher::solid($typed);
        $other = SheetNameMatcher::solid($known);
        if ($one === $other) {
            return 0;
        }

        $letters = self::letterDistance($one, $other);
        $words = $this->wordDistance($this->matcher->words($typed), $this->matcher->words($known));

        return $letters <= self::MAX_LETTERS_APART ? min($letters, $words ?? $letters) : $words;
    }

    /**
     * Every word of the shorter name needs its own equal or alike word in the longer one. The last typed word may
     * still be half written.
     *
     * @param  list<string>  $typed
     * @param  list<string>  $known
     */
    private function wordDistance(array $typed, array $known): ?int
    {
        $typedIsShorter = count($typed) <= count($known);
        [$short, $long] = $typedIsShorter ? [$typed, $known] : [$known, $typed];
        if (count($short) < 2) {
            return null;
        }

        $distance = count($long) - count($short);
        $rest = array_diff_key($short, $this->takeEqual($short, $long));
        foreach ($rest as $at => $word) {
            $unfinished = $typedIsShorter && $at === count($short) - 1;
            $match = $this->alikeAt($word, $long, $unfinished);
            if ($match === null) {
                return null;
            }

            unset($long[$match]);
            $distance++;
        }

        return max(1, $distance);
    }

    /**
     * Equal words are paired first, so a near word never takes the place of an equal one.
     *
     * @param  list<string>  $short
     * @param  array<int, string>  $long  the paired words are removed
     * @return array<int, true> the positions of the paired words of the shorter name
     */
    private function takeEqual(array $short, array &$long): array
    {
        $paired = [];
        foreach ($short as $at => $word) {
            $match = array_search($word, $long, true);
            if ($match !== false) {
                unset($long[$match]);
                $paired[$at] = true;
            }
        }

        return $paired;
    }

    /** @param  array<int, string>  $long */
    private function alikeAt(string $word, array $long, bool $unfinished): ?int
    {
        foreach ($long as $at => $other) {
            if ($this->matcher->alike($word, $other) || ($unfinished && str_starts_with($other, $word))) {
                return $at;
            }
        }

        return null;
    }

    /** PHP's levenshtein counts bytes and an Arabic letter has two, so each letter is first mapped to one byte. */
    private static function letterDistance(string $one, string $other): int
    {
        $bytes = [];
        foreach (array_unique([...mb_str_split($one), ...mb_str_split($other)]) as $letter) {
            $bytes[$letter] = chr(count($bytes) % 256);
        }

        return levenshtein(strtr($one, $bytes), strtr($other, $bytes));
    }
}
