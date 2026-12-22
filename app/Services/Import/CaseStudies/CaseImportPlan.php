<?php

namespace App\Services\Import\CaseStudies;

use App\Enums\ImportDiffKind;
use App\Services\Import\Diff\ImportDiffRow;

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

    /** @return list<ImportDiffRow> the rows that differ from the registry, which need a choice before the save */
    public function diffs(): array
    {
        return array_values(array_filter(array_map(fn (CaseImportPlanRow $row): ?ImportDiffRow => $row->diff, $this->rows)));
    }

    /** @return int how many registry people take the file's values */
    public function overwrites(): int
    {
        return count(array_filter($this->rows, fn (CaseImportPlanRow $row): bool => $row->useFile && $row->person !== null));
    }

    /** @return int how many studies take the file's governorate while the person keeps their place */
    public function studyGovernorateOverrides(): int
    {
        return count(array_filter($this->rows, fn (CaseImportPlanRow $row): bool => $row->studyGovernorateId() !== null));
    }

    /** @return array{counts: array<string, int>, rows: list<array<string, mixed>>} the differing rows and their count by kind (personal values are shown to the signed-in user only) */
    private function diffPreview(): array
    {
        $diffs = $this->diffs();
        $counts = [];
        foreach (ImportDiffKind::cases() as $kind) {
            $counts[$kind->value] = count(array_filter($diffs, fn (ImportDiffRow $diff): bool => $diff->kind === $kind));
        }

        return ['counts' => $counts, 'rows' => array_map(fn (ImportDiffRow $diff): array => $diff->toArray(), $diffs)];
    }

    /**
     * @return list<array{row: int, name: string, kind: string}> the sender of each row and how it was understood (committee, governorate or other), so a typo in a committee's name is seen before the import
     */
    public function senders(): array
    {
        $senders = [];
        foreach ($this->rows as $planned) {
            $sender = $planned->row->sender;
            $sender === null || $senders[] = ['row' => $planned->row->number, 'name' => $sender['sender_name'], 'kind' => $planned->row->senderKind ?? $sender['sender_type']];
        }

        return $senders;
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
            'diffs' => $this->diffPreview(),
            'senders' => $this->senders(),
        ];
    }
}
