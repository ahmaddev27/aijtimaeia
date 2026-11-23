<?php

namespace App\Services\Search;

/**
 * Splits a normalised name into the FULLTEXT expression (words of 3+ letters)
 * and the LIKE words (shorter ones). See docs/DATA_MODEL.md 7.3.
 */
final readonly class NameSearchTerms
{
    public const FULLTEXT_MIN_LENGTH = 3;

    /** Boolean-mode operators a user must never be able to inject. */
    private const OPERATORS = '/[+\-<>()~*"@]/u';

    /**
     * @param  list<string>  $likeWords
     */
    public function __construct(public ?string $fulltext, public array $likeWords) {}

    public static function fromNormalized(string $normalized): self
    {
        $words = preg_split('/\s+/u', $normalized, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_filter(array_map(self::clean(...), $words), fn (string $word): bool => $word !== ''));

        $long = array_values(array_filter($words, fn (string $word): bool => mb_strlen($word) >= self::FULLTEXT_MIN_LENGTH));
        $short = array_values(array_filter($words, fn (string $word): bool => mb_strlen($word) < self::FULLTEXT_MIN_LENGTH));

        return new self(
            $long === [] ? null : implode(' ', array_map(fn (string $word): string => '+'.$word.'*', $long)),
            $short,
        );
    }

    /**
     * Matches a word start: at the beginning of the name or after a space.
     *
     * @return array{0: string, 1: string}
     */
    public static function likePatterns(string $word): array
    {
        $escaped = addcslashes($word, '%_\\');

        return [$escaped.'%', '% '.$escaped.'%'];
    }

    private static function clean(string $word): string
    {
        return trim((string) preg_replace(self::OPERATORS, '', $word));
    }
}
