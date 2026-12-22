<?php

namespace App\Rules;

use App\Services\Import\CaseStudies\CaseImportColumns;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The rows an import page leaves out: a list of Excel row numbers, sent as ONE JSON field like the corrections (decoded
 * by `ImportCorrectionsRule::decode`). Every number is a data row the reader can accept, none repeats, and the list is
 * as long as the file may be at most, so a request can neither address a row the file cannot have nor grow without limit.
 * Whether the file really has each row is decided against the sheet, where it is a file error.
 */
final class ImportExclusionsRule implements ValidationRule
{
    private const FIRST_DATA_ROW = 2;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        is_array($value) && $this->valid($value) || $fail((string) __('case_study_import.errors.exclusions_invalid'));
    }

    /** @param  array<int|string, mixed>  $rows */
    private function valid(array $rows): bool
    {
        if (! array_is_list($rows) || count($rows) > CaseImportColumns::MAX_ROWS) {
            return false;
        }

        foreach ($rows as $number) {
            if (! is_int($number) || $number < self::FIRST_DATA_ROW || $number > CaseImportColumns::MAX_PHYSICAL_ROWS) {
                return false;
            }
        }

        // Only after every item is known to be an int: array_unique would turn a nested array into a string.
        return count(array_unique($rows)) === count($rows);
    }
}
