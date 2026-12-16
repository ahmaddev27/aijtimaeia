<?php

namespace App\Services\Search;

use App\Enums\SearchType;
use App\Support\ArabicNormalizer;
use App\Support\NumericText;

/** Decides what the search box input means. See docs/DATA_MODEL.md 7.4. */
final class SearchQueryClassifier
{
    private const NATIONAL_ID_LENGTH = 9;

    private const PHONE_LENGTH = 10;

    private const PHONE_PREFIX_MIN_LENGTH = 3;

    /** The fewest digits that search an ID prefix, and the width of `persons.national_id` as the most. */
    public const ID_PREFIX_MIN_LENGTH = 3;

    public const ID_PREFIX_MAX_LENGTH = 12;

    private const NAME_MIN_LETTERS = 2;

    public function classify(?string $input): SearchQuery
    {
        $input = trim((string) $input);
        $compact = $this->compactDigits($input);

        if ($compact === '') {
            return SearchQuery::none();
        }

        return ctype_digit($compact) ? $this->classifyDigits($compact) : $this->classifyName($input);
    }

    /** Western digits, with spaces and thousands/decimal separators removed. */
    private function compactDigits(string $input): string
    {
        return (string) preg_replace('/[,\x{060C}\x{066B}\x{066C}]/u', '', NumericText::sanitize($input));
    }

    private function classifyDigits(string $digits): SearchQuery
    {
        $length = strlen($digits);
        $startsLikePhone = str_starts_with($digits, '05');

        return match (true) {
            $length === self::NATIONAL_ID_LENGTH => new SearchQuery(SearchType::NationalId, $digits),
            $length === self::PHONE_LENGTH && $startsLikePhone => new SearchQuery(SearchType::PhoneFull, $digits),
            $length >= self::PHONE_PREFIX_MIN_LENGTH && $length < self::PHONE_LENGTH && $startsLikePhone => new SearchQuery(SearchType::PhonePrefix, $digits),
            $length < self::ID_PREFIX_MIN_LENGTH => new SearchQuery(SearchType::NumberTooShort),
            $length <= self::ID_PREFIX_MAX_LENGTH => new SearchQuery(SearchType::IdPrefix, $digits),
            default => new SearchQuery(SearchType::InvalidNumber),
        };
    }

    private function classifyName(string $input): SearchQuery
    {
        $normalized = ArabicNormalizer::forSearch($input);
        $letters = mb_strlen(str_replace(' ', '', $normalized));

        return $letters < self::NAME_MIN_LETTERS
            ? new SearchQuery(SearchType::NameTooShort)
            : new SearchQuery(SearchType::Name, $normalized);
    }
}
