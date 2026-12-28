<?php

namespace App\Services\Correspondences;

use App\Services\Pdf\CorrespondencePhraseBuilder;

/**
 * Turns a case description into the reason an individual letter prints after «حيث أنه يمر بـ». The sentence template
 * is fixed, so a description that does not already start with «يعاني من» or «يمر بـ» is
 * introduced with «الوضع التالي:» to keep the official sentence correct Arabic whatever the employee wrote.
 */
final class LetterReason
{
    private const INTRODUCTION = 'الوضع التالي: ';

    /** «يعاني من» or «يمر بـ» at the start of a typed text; only the first is followed by a space or by nothing. */
    private const TYPED_LEAD = '/^(?:[يت]عاني\s+من(?:\s+|$)|[يت]مر\s+ب(?:ـ+\s*)?)/u';

    /** Words that may stand before «يعاني من» in a description («حيث أن الأخ المذكور يعاني من ...», «حيث أنه يعاني من ...»). */
    private const LEAD_WORDS = '(?:حيث(?:\s+(?:أن|إن|ان))?|(?:أنه|إنه|انه|أنها|إنها|انها)|المذكور(?:ة)?(?:\s+أعلاه)?|الأخ|الأخت)';

    public static function from(?string $description): string
    {
        $text = self::tidy((string) $description);

        if ($text === '') {
            return CorrespondencePhraseBuilder::DEFAULT_REASON;
        }

        $rest = self::afterSuffering($text);

        return $rest === null ? self::INTRODUCTION.$text : $rest;
    }

    /**
     * The reason of a stored letter as from() makes it now. Letters made before 2026-12-28 hold «الوضع التالي: يمر بـ ...»,
     * which would repeat the «يمر» of the sentence.
     */
    public static function stored(?string $reason): ?string
    {
        if ($reason === null || ! str_starts_with($reason, self::INTRODUCTION)) {
            return $reason;
        }

        return self::afterSuffering(substr($reason, strlen(self::INTRODUCTION))) ?? $reason;
    }

    /**
     * The text typed on the letter's own page: tidied like from(), and no introduction is added. '' (an empty field, or
     * one that holds only the introduction) prints dotted lines to be filled by pen.
     */
    public static function typed(?string $text): string
    {
        $rest = (string) preg_replace(self::TYPED_LEAD, '', self::tidy((string) $text));

        return $rest === 'الوضع التالي' ? '' : $rest;
    }

    /** One line, no stray spaces, no closing punctuation: the sentence supplies its own full stop. */
    private static function tidy(string $text): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        // Not rtrim(): its list is bytes, and these Arabic marks are two bytes each.
        return trim((string) preg_replace('/[.\x{060C}\x{061B},;:\s]+$/u', '', $text));
    }

    /** What follows «يعاني من», «تعاني من» or the first person «أعاني من» / «نعاني من» when the description starts with it, or «يمر بـ» in the same forms, else null. */
    private static function afterSuffering(string $text): ?string
    {
        $pattern = '/^(?:'.self::LEAD_WORDS.'\s+)*(?:[يتأان]عاني\s+من\s+|[يتأان]مر\s+ب(?:ـ+\s*)?)(.+)$/u';

        if (preg_match($pattern, $text, $matches) !== 1) {
            return null;
        }

        $rest = trim($matches[1]);

        return $rest === '' ? null : $rest;
    }
}
