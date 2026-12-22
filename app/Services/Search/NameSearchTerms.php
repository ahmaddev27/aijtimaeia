<?php

namespace App\Services\Search;

use App\Support\ArabicNormalizer;
use Illuminate\Database\Eloquent\Builder;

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
            $long === [] ? null : implode(' ', array_map(self::group(...), $long)),
            $short,
        );
    }

    /**
     * The stored names join «ابو X» and «عبد الX» into one word, so a plain word also matches those joined forms.
     * Kept on the query side: the stored name columns (and their FULLTEXT index) are not rewritten.
     */
    private static function group(string $word): string
    {
        if (str_starts_with($word, 'ابو') || str_starts_with($word, 'عبد')) {
            return '+'.$word.'*';
        }

        $forms = [$word.'*'];
        if (str_starts_with($word, 'ال') && mb_strlen($word) > 2) {
            $forms[] = 'عبد'.$word.'*';
        }
        $forms[] = 'ابو'.$word.'*';

        return '+('.implode(' ', $forms).')';
    }

    /**
     * Matches a word start: at the beginning of the name or after a space, also as the second part of an «ابو» name.
     *
     * @return list<string>
     */
    public static function likePatterns(string $word): array
    {
        $escaped = addcslashes($word, '%_\\');

        return [$escaped.'%', '% '.$escaped.'%', 'ابو'.$escaped.'%', '% ابو'.$escaped.'%'];
    }

    /**
     * Adds the AND condition for one short word: a word-start LIKE on any of the given columns.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     */
    public static function whereLikeWord(Builder $query, string $word, array $columns): void
    {
        $patterns = self::likePatterns($word);
        $query->where(function (Builder $name) use ($columns, $patterns): void {
            foreach ($columns as $column) {
                foreach ($patterns as $pattern) {
                    $name->orWhere($column, 'like', $pattern);
                }
            }
        });
    }

    /**
     * Narrows a query to the names holding every word: FULLTEXT for long words, a word-start LIKE for short ones.
     * The search text is normalised here, so any caller gets the same matching as the persons search.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function narrow(Builder $query, string $search, string $column = 'search_name'): Builder
    {
        $terms = self::fromNormalized(ArabicNormalizer::forSearch($search));

        if ($terms->fulltext !== null) {
            $query->whereRaw("MATCH({$column}) AGAINST (? IN BOOLEAN MODE)", [$terms->fulltext]);
        }

        foreach ($terms->likeWords as $word) {
            self::whereLikeWord($query, $word, [$column]);
        }

        return $query;
    }

    private static function clean(string $word): string
    {
        return trim((string) preg_replace(self::OPERATORS, '', $word));
    }
}
