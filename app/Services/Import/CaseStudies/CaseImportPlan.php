<?php

namespace App\Services\Import\CaseStudies;

/** The outcome of reading and checking a file: what the preview shows, and what the commit writes when `ok()`. */
final readonly class CaseImportPlan
{
    private const SHOWN_ISSUES = 300;

    /**
     * @param  list<string>  $fileErrors
     * @param  list<CaseImportIssue>  $errors
     * @param  list<CaseImportIssue>  $warnings
     * @param  list<CaseImportPlanRow>  $rows
     */
    public function __construct(
        public array $fileErrors,
        public array $errors,
        public array $warnings,
        public array $rows,
    ) {}

    public static function fileFailed(string ...$messages): self
    {
        return new self(array_values($messages), [], [], []);
    }

    public function ok(): bool
    {
        return $this->fileErrors === [] && $this->errors === [] && $this->rows !== [];
    }

    /** @return array<string, mixed> counts only: no name, id or other cell value leaves the server in a summary */
    public function summary(): array
    {
        $new = count(array_filter($this->rows, fn (CaseImportPlanRow $row): bool => $row->person === null));

        return ['rows' => count($this->rows), 'new_people' => $new, 'known_people' => count($this->rows) - $new];
    }

    /** @return array<string, mixed> */
    public function toPreview(): array
    {
        return [
            'ok' => $this->ok(),
            'file_errors' => $this->fileErrors,
            'errors' => array_map(fn (CaseImportIssue $issue): array => $issue->toArray(), array_slice($this->errors, 0, self::SHOWN_ISSUES)),
            'errors_total' => count($this->errors),
            'warnings' => array_map(fn (CaseImportIssue $issue): array => $issue->toArray(), array_slice($this->warnings, 0, self::SHOWN_ISSUES)),
            'warnings_total' => count($this->warnings),
            'summary' => $this->summary(),
        ];
    }
}
