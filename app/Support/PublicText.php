<?php

namespace App\Support;

/** Cleans text that came from a public form, which is untrusted. */
final class PublicText
{
    /**
     * Removes bidi overrides and isolates (they reorder what a reader sees) and control characters. The joiners
     * (ZWNJ, ZWJ) and the direction marks (LRM, RLM) that Arabic text uses stay.
     */
    public static function clean(string $value, bool $keepNewlines = false): string
    {
        $text = (string) preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}\x{0080}-\x{009F}]/u', '', $value);
        $text = $keepNewlines ? str_replace("\r\n", "\n", $text) : $text;

        return (string) preg_replace($keepNewlines ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', '', $text);
    }
}
