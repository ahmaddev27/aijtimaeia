<?php

namespace App\Services\Import\CaseStudies;

/** One line of the preview: the Excel row, the Arabic header of the column (null for the row as a whole), and the message. */
final readonly class CaseImportIssue
{
    public function __construct(
        public int $row,
        public ?string $column,
        public string $message,
    ) {}

    public static function forColumn(int $row, string $key, string $message): self
    {
        return new self($row, CaseImportColumns::HEADERS[$key] ?? null, $message);
    }

    /** @return array{row: int, column: string|null, message: string} */
    public function toArray(): array
    {
        return ['row' => $this->row, 'column' => $this->column, 'message' => $this->message];
    }
}
