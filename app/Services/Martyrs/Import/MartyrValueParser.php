<?php

namespace App\Services\Martyrs\Import;

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Enums\MartyrRank;
use App\Support\ArabicNormalizer;
use App\Support\NationalId;
use App\Support\NumericText;
use App\Support\PhoneNormalizer;

/** Reads the free text of the lists into the values the columns store. */
final class MartyrValueParser
{
    private const ID_MAX = 20;

    private const PHONE_MAX = 20;

    /** Spellings after ArabicNormalizer::forSearch (ة is ه, أ is ا, ء is dropped). */
    private const MARITAL = [
        'متزوج' => MaritalStatus::Married, 'متزوجه' => MaritalStatus::Married,
        'اعزب' => MaritalStatus::Single, 'عزبا' => MaritalStatus::Single, 'انسه' => MaritalStatus::Single,
        'مطلق' => MaritalStatus::Divorced, 'مطلقه' => MaritalStatus::Divorced,
        'منفصل' => MaritalStatus::Divorced, 'منفصله' => MaritalStatus::Divorced,
        'ارمل' => MaritalStatus::Widowed, 'ارمله' => MaritalStatus::Widowed,
    ];

    private const FEMALE_WORDS = ['متزوجه', 'انسه', 'عزبا', 'ارمله', 'مطلقه', 'منفصله', 'شهيده'];

    public static function maritalStatus(string $text): ?MaritalStatus
    {
        return self::MARITAL[ArabicNormalizer::forSearch($text)] ?? null;
    }

    /** Only a form that can mean one gender decides it; the generic masculine of the lists proves nothing. */
    public static function gender(string $marital, string $status, string $relation): ?Gender
    {
        $forms = [ArabicNormalizer::forSearch($marital), ArabicNormalizer::forSearch($status)];
        $relation = ArabicNormalizer::forSearch($relation);

        return match (true) {
            array_intersect($forms, self::FEMALE_WORDS) !== [], str_ends_with($relation, 'ها') => Gender::Female,
            $relation === 'زوجته' => Gender::Male,
            default => null,
        };
    }

    /** @return array{0: ?MartyrRank, 1: ?string} the rank and, for any other title, the title as written */
    public static function rank(string $title): array
    {
        $normalized = ArabicNormalizer::forSearch($title);
        if ($normalized === '') {
            return [null, null];
        }

        foreach (MartyrRank::cases() as $rank) {
            if ($rank !== MartyrRank::Other && ArabicNormalizer::forSearch($rank->label()) === $normalized) {
                return [$rank, null];
            }
        }

        return [MartyrRank::Other, mb_substr($title, 0, 150)];
    }

    /**
     * An id is kept as typed even when it is wrong, so staff can see and correct it; text without digits is no id.
     * One digit repeated (0, 000000000) is a placeholder: stored, it would make the next such row look like a repeat.
     *
     * @return array{0: ?string, 1: IdStatus}
     */
    public static function nationalId(mixed $cell): array
    {
        $result = NationalId::inspect($cell);
        if ($result->normalized !== null) {
            return [$result->normalized, $result->status];
        }

        $digits = $result->raw === null ? null : NumericText::toDigits($result->raw);

        $isPlaceholder = $digits === null || count_chars($digits, 3) === $digits[0];

        return [$isPlaceholder ? null : mb_substr($digits, 0, self::ID_MAX), $result->status];
    }

    /**
     * Up to two mobile numbers; anything else is kept as typed so no contact is lost.
     *
     * @return array{0: ?string, 1: ?string, 2: bool} primary, alternative, whether it was readable
     */
    public static function phones(mixed $cell): array
    {
        $phones = PhoneNormalizer::extract($cell);
        if ($phones !== []) {
            return [$phones[0], $phones[1] ?? null, true];
        }

        $text = self::text($cell);

        return $text === '' ? [null, null, true] : [mb_substr($text, 0, self::PHONE_MAX), null, false];
    }

    /** The cell as clean display text; a number keeps all its digits. */
    public static function text(mixed $cell): string
    {
        if (is_float($cell) && floor($cell) === $cell) {
            $cell = sprintf('%.0f', $cell);
        }

        return ArabicNormalizer::forDisplay($cell);
    }
}
