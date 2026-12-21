<?php

namespace App\Services\Import\CaseStudies;

/** The cell helpers both row parsers share: take a converted value or record its error, and the required checks. */
trait ParsesCells
{
    /**
     * Applies a converter that does not accept an empty cell: an empty cell gives null without an error.
     *
     * @param  array<string, mixed>  $cells
     * @param  callable(mixed): CellResult  $convert
     * @param  list<CaseImportIssue>  $issues
     */
    private function takeRequired(int $number, string $key, array $cells, callable $convert, array &$issues): mixed
    {
        $cell = $cells[$key] ?? null;

        return CaseImportConverter::isEmpty($cell) ? null : $this->take($number, $key, $convert($cell), $issues);
    }

    /** @param  list<CaseImportIssue>  $issues */
    private function take(int $number, string $key, CellResult $result, array &$issues): mixed
    {
        $result->failed() && $issues[] = CaseImportIssue::forColumn($number, $key, (string) $result->error);

        return $result->value;
    }

    /** @param  list<CaseImportIssue>  $issues */
    private function requireValue(int $number, string $key, mixed $value, array &$issues): mixed
    {
        $value === null && ! $this->hasIssue($issues, $number, $key) && $issues[] = $this->required($number, $key);

        return $value;
    }

    /** @param  list<CaseImportIssue>  $issues */
    private function hasIssue(array $issues, int $number, string $key): bool
    {
        foreach ($issues as $issue) {
            if ($issue->row === $number && $issue->column === CaseImportColumns::HEADERS[$key]) {
                return true;
            }
        }

        return false;
    }

    private function required(int $number, string $key): CaseImportIssue
    {
        return CaseImportIssue::forColumn($number, $key, (string) __('case_study_import.errors.required'));
    }
}
