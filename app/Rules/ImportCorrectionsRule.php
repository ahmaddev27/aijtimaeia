<?php

namespace App\Rules;

use App\Services\Import\CaseStudies\CaseImportColumns;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The corrections an import page sends: Excel row number => column key => text. Only the columns of that import's
 * template may be named, the rows are bounded by what the reader accepts, and every text is short, so a request can
 * neither address a cell the file cannot have nor grow without a limit.
 */
final class ImportCorrectionsRule implements ValidationRule
{
    /** A page sends all its corrections as ONE JSON field: a field per cell would pass PHP's max_input_vars and be dropped. */
    private const MAX_JSON_BYTES = 1_000_000;

    private const MAX_DEPTH = 4;

    private const MAX_CELLS = 6000;

    private const MAX_LENGTH = 5000;

    private const FIRST_DATA_ROW = 2;

    /** @param  list<string>  $keys  the column keys of the import's template */
    public function __construct(private readonly array $keys) {}

    /**
     * The corrections field as the page sends it, JSON text, turned into the rows it holds. Anything else, too long or
     * not valid JSON becomes `false`, which the rule refuses with the same message as every other bad correction.
     */
    public static function decode(mixed $raw): mixed
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (! is_string($raw) || strlen($raw) > self::MAX_JSON_BYTES) {
            return false;
        }

        try {
            $rows = json_decode($raw, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        return is_array($rows) ? $rows : false;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        is_array($value) && $this->valid($value) || $fail((string) __('case_study_import.errors.corrections_invalid'));
    }

    /** @param  array<int|string, mixed>  $rows */
    private function valid(array $rows): bool
    {
        if (count($rows) > CaseImportColumns::MAX_ROWS) {
            return false;
        }

        $cells = 0;
        foreach ($rows as $number => $values) {
            if (! $this->validRow($number, $values)) {
                return false;
            }
            $cells += count($values);
        }

        return $cells <= self::MAX_CELLS;
    }

    private function validRow(int|string $number, mixed $values): bool
    {
        if (! is_int($number) || $number < self::FIRST_DATA_ROW || $number > CaseImportColumns::MAX_PHYSICAL_ROWS || ! is_array($values)) {
            return false;
        }

        foreach ($values as $key => $text) {
            if (! in_array($key, $this->keys, true) || ! $this->validText($text)) {
                return false;
            }
        }

        return true;
    }

    private function validText(mixed $text): bool
    {
        return $text === null || (is_string($text) && mb_check_encoding($text, 'UTF-8') && mb_strlen($text) <= self::MAX_LENGTH);
    }
}
