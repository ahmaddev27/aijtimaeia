<?php

namespace App\Services\SheetCheck;

/**
 * Which names of the sheet a known name is worth comparing with. Every relation but «exact», and «similar», needs two
 * equal canonical words, so blocking by unordered pairs of them proposes every match there can be; exact names are
 * found by the hash of the name without spaces.
 */
final class SheetNameIndex
{
    /** @var array<array-key, list<string>> the name without spaces => the sheet's names */
    private array $solid = [];

    /** @var array<string, list<string>> two words => the sheet's names that hold both */
    private array $pairs = [];

    /** @var array<array-key, list<string>> a name of the sheet => its canonical words */
    private array $words = [];

    /** @param  list<string>  $keys  distinct names of the sheet */
    public function __construct(SheetNameMatcher $matcher, array $keys)
    {
        foreach ($keys as $key) {
            $this->solid[SheetNameMatcher::solid($key)][] = $key;
            $this->words[$key] = $matcher->words($key);
            foreach (self::pairsOf($this->words[$key]) as $pair) {
                $this->pairs[$pair][] = $key;
            }
        }
    }

    /** @return list<string> the sheet's names that are exactly this one */
    public function exact(string $knownKey): array
    {
        return $this->solid[SheetNameMatcher::solid($knownKey)] ?? [];
    }

    /**
     * @param  list<string>  $knownWords
     * @return list<string> the sheet's names that share two words with them
     */
    public function proposals(array $knownWords): array
    {
        $found = [];
        foreach (self::pairsOf($knownWords) as $pair) {
            foreach ($this->pairs[$pair] ?? [] as $key) {
                $found[$key] = $key;
            }
        }

        return array_values($found);
    }

    /** @return list<string> the canonical words of one of the sheet's names */
    public function words(string $key): array
    {
        return $this->words[$key] ?? [];
    }

    /**
     * @param  list<string>  $words
     * @return array<string, string> each unordered pair once
     */
    private static function pairsOf(array $words): array
    {
        $pairs = [];
        $count = count($words);
        for ($i = 0; $i < $count - 1; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $pair = strcmp($words[$i], $words[$j]) <= 0 ? $words[$i].' '.$words[$j] : $words[$j].' '.$words[$i];
                $pairs[$pair] = $pair;
            }
        }

        return $pairs;
    }
}
