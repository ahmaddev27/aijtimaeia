<?php

namespace App\Services\Search;

use App\Services\SheetCheck\SheetNameMatcher;

/**
 * The boolean FULLTEXT expressions that gather the candidates of «close names», strictest first. One misspelt word
 * must not lose the person, so later expressions ask for only the start of one word, then for any two words.
 */
final class CloseNameQuery
{
    /** More words only multiply the combinations without narrowing the candidates. */
    private const MAX_WORDS = 5;

    private const PREFIX_LETTERS = 2;

    public function __construct(private readonly SheetNameMatcher $matcher) {}

    /**
     * @param  string  $normalized  already through ArabicNormalizer::forSearch
     * @return list<string> empty when no word is long enough for the index
     */
    public function tiers(string $normalized): array
    {
        $words = $this->indexedWords($normalized);

        if (count($words) < 2) {
            return $words === [] ? [] : [NameSearchTerms::group($words[0])];
        }

        $tiers = [$this->required($words), $this->oneWordLoosened($words)];

        return count($words) > 2 ? [...$tiers, $this->anyTwo($words)] : $tiers;
    }

    /** @return list<string> */
    private function indexedWords(string $normalized): array
    {
        $words = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $long = array_filter($words, fn (string $word): bool => mb_strlen($word) >= NameSearchTerms::FULLTEXT_MIN_LENGTH);

        return array_slice(array_values($long), 0, self::MAX_WORDS);
    }

    /** @param  list<string>  $words */
    private function required(array $words): string
    {
        return implode(' ', array_map(NameSearchTerms::group(...), $words));
    }

    /** @param  list<string>  $words */
    private function oneWordLoosened(array $words): string
    {
        $options = array_map(
            fn (int $at): string => '('.$this->required(array_values(array_replace($words, [$at => $this->start($words[$at])]))).')',
            array_keys($words),
        );

        return implode(' ', $options);
    }

    /** @param  list<string>  $words */
    private function anyTwo(array $words): string
    {
        $options = [];
        foreach ($words as $at => $first) {
            foreach (array_slice($words, $at + 1) as $second) {
                $options[] = '('.$this->required([$first, $second]).')';
            }
        }

        return implode(' ', $options);
    }

    /** The first letters of a word, after its «ال», «عبد» or «ابو», which thousands of names share. */
    private function start(string $word): string
    {
        $core = $this->matcher->words($word)[0] ?? $word;

        return mb_substr($word, 0, mb_strlen($word) - mb_strlen($core) + self::PREFIX_LETTERS);
    }
}
