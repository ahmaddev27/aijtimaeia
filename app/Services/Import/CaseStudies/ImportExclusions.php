<?php

namespace App\Services\Import\CaseStudies;

/**
 * The rows the user left out of the import on the import page (owner request 2026-12-22): a row with an error the team
 * cannot fix, such as an identity number it does not have. They are the Excel row numbers only; the rows are dropped
 * from the sheet before the check, so an excluded row produces no error, no warning, no difference and no study, and the
 * file itself is never edited. This reverses the earlier rule that an error row could not be skipped.
 */
final readonly class ImportExclusions
{
    /** @var list<int> the Excel row numbers, ascending and without repeats */
    public array $rows;

    /** @param  list<int>  $rows */
    public function __construct(array $rows = [])
    {
        $unique = array_values(array_unique($rows));
        sort($unique);
        $this->rows = $unique;
    }

    public static function none(): self
    {
        return new self;
    }

    /** @param  array<int|string, mixed>  $input  the validated request data */
    public static function fromInput(array $input): self
    {
        return new self(array_map('intval', array_values($input)));
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    public function count(): int
    {
        return count($this->rows);
    }

    /** A fingerprint of the excluded rows, the same whatever order the request listed them in; empty for none. */
    public function digest(): string
    {
        return $this->isEmpty() ? '' : hash('sha256', implode(',', $this->rows));
    }

    /**
     * The sheet without the excluded rows.
     *
     * @throws CaseImportFileException when a row is not in the file, or when no row is left
     */
    public function apply(CaseImportSheet $sheet): CaseImportSheet
    {
        if ($this->isEmpty()) {
            return $sheet;
        }

        foreach ($this->rows as $number) {
            isset($sheet->rows[$number]) || throw CaseImportFileException::exclusionOutsideFile();
        }

        $rows = array_diff_key($sheet->rows, array_flip($this->rows));
        $rows === [] && throw CaseImportFileException::allExcluded();

        return new CaseImportSheet($sheet->header, $rows);
    }
}
