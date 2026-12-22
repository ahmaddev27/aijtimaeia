<?php

namespace App\Services\Import\CaseStudies;

use RuntimeException;

/** A problem with the file as a whole; the message is Arabic, fixed, and never holds a cell value. */
final class CaseImportFileException extends RuntimeException
{
    public static function unreadable(): self
    {
        return new self((string) __('case_study_import.errors.unreadable'));
    }

    public static function empty(): self
    {
        return new self((string) __('case_study_import.errors.empty'));
    }

    public static function tooManyRows(): self
    {
        return new self((string) __('case_study_import.errors.too_many_rows', ['max' => CaseImportColumns::MAX_ROWS]));
    }

    public static function correctionOutsideFile(): self
    {
        return new self((string) __('case_study_import.errors.correction_outside_file'));
    }

    public static function exclusionOutsideFile(): self
    {
        return new self((string) __('case_study_import.errors.exclusion_outside_file'));
    }

    public static function allExcluded(): self
    {
        return new self((string) __('case_study_import.errors.all_excluded'));
    }
}
