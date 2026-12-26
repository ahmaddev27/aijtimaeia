<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckStatus;

/** One finished check: what was read from the file, and the answer for each of its rows in the order of the file. */
final readonly class SheetCheckResult
{
    /** @param  list<SheetRowResult>  $rows */
    public function __construct(public string $fileHash, public SheetFile $file, public array $rows) {}

    /** Neither a name nor an ID column was found: the user has to point at one. */
    public function needsColumns(): bool
    {
        return ! $this->file->columns->usable();
    }

    /** @return list<SheetRowResult> the rows of one status, without the repeated ones */
    public function withStatus(SheetCheckStatus $status): array
    {
        return array_values(array_filter($this->rows, fn (SheetRowResult $row): bool => $row->status === $status && $row->duplicateOf === null));
    }

    /**
     * Counts only. A person repeated in the sheet is one person, so rows = people + duplicates and
     * people = received + not_received + review + not_found.
     *
     * @return array{rows: int, people: int, received: int, not_received: int, review: int, not_found: int, duplicates: int, amount_differs: int, date_differs: int, ignored: int}
     */
    public function summary(): array
    {
        $duplicates = count(array_filter($this->rows, fn (SheetRowResult $row): bool => $row->duplicateOf !== null));

        return [
            'rows' => count($this->rows),
            'people' => count($this->rows) - $duplicates,
            'received' => count($this->withStatus(SheetCheckStatus::Received)),
            'not_received' => count($this->withStatus(SheetCheckStatus::NotReceived)),
            'review' => count($this->withStatus(SheetCheckStatus::Review)),
            'not_found' => count($this->withStatus(SheetCheckStatus::NotFound)),
            'duplicates' => $duplicates,
            'amount_differs' => $this->countNoted(SheetCheckNote::AmountDiffers),
            'date_differs' => $this->countNoted(SheetCheckNote::DateDiffers),
            'ignored' => $this->file->ignoredCount,
        ];
    }

    private function countNoted(SheetCheckNote $note): int
    {
        return count(array_filter($this->rows, fn (SheetRowResult $row): bool => $row->duplicateOf === null && $row->has($note)));
    }
}
