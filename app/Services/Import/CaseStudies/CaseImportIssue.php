<?php

namespace App\Services\Import\CaseStudies;

/**
 * One line of the preview: the Excel row, the Arabic header of the column (null for the row as a whole), and the message.
 * A line tied to a cell of the file also knows the column key and, once `annotate()` ran, the text the parser saw, so
 * the page can offer the cell for a correction (owner request 2026-12-22).
 */
final readonly class CaseImportIssue
{
    public function __construct(
        public int $row,
        public ?string $column,
        public string $message,
        public ?string $key = null,
        public ?string $value = null,
    ) {}

    public static function forColumn(int $row, string $key, string $message): self
    {
        return new self($row, CaseImportColumns::HEADERS[$key] ?? null, $message, $key);
    }

    /**
     * Gives each issue the text of its cell. An issue about a column the file does not have loses its key: there is no cell to fix.
     *
     * @param  list<CaseImportIssue>  $issues
     * @param  array<int, array<string, mixed>>  $cells  Excel row number => column key => cell, corrections included
     * @return list<CaseImportIssue>
     */
    public static function annotate(array $issues, array $cells): array
    {
        return array_map(
            fn (self $issue): self => $issue->key !== null && array_key_exists($issue->key, $cells[$issue->row] ?? [])
                ? new self($issue->row, $issue->column, $issue->message, $issue->key, CaseImportConverter::shown($cells[$issue->row][$issue->key]))
                : new self($issue->row, $issue->column, $issue->message),
            $issues,
        );
    }

    /** @return array{row: int, column: string|null, message: string, key: string|null, value: string|null} */
    public function toArray(): array
    {
        return ['row' => $this->row, 'column' => $this->column, 'message' => $this->message, 'key' => $this->key, 'value' => $this->value];
    }
}
