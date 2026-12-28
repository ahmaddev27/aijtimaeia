<?php

namespace App\Services\StructureCheck;

use App\Enums\StructureCheckStatus;
use App\Services\SheetCheck\SheetFile;

/**
 * One check of one worksheet. Nothing of it is stored.
 *
 * @phpstan-import-type StructureCard from StructureCheckRowVerdict
 */
final readonly class StructureCheckResult
{
    /**
     * @param  list<StructureCheckRowVerdict>  $rows  one per row of the file, in its order; empty when columns are needed
     * @param  array<int, StructureCard>  $cards  the candidates of the rows that need a choice, by person id
     */
    public function __construct(
        public string $fileHash,
        public SheetFile $file,
        public array $rows,
        public array $cards = [],
    ) {}

    public function needsColumns(): bool
    {
        return ! $this->file->columns->usable();
    }

    /**
     * Counts only, so it is safe for the audit entry. rows = ok + differs + missing + choose.
     *
     * @return array{rows: int, ok: int, differs: int, missing: int, choose: int, repeated: int, ignored: int}
     */
    public function summary(): array
    {
        $statuses = array_count_values(array_map(fn (StructureCheckRowVerdict $row): string => $row->status->value, $this->rows));

        return [
            'rows' => count($this->rows),
            'ok' => $statuses[StructureCheckStatus::Matching->value] ?? 0,
            'differs' => $statuses[StructureCheckStatus::Differing->value] ?? 0,
            'missing' => $statuses[StructureCheckStatus::NotInStructure->value] ?? 0,
            'choose' => $statuses[StructureCheckStatus::NeedsChoice->value] ?? 0,
            'repeated' => count(array_filter($this->rows, fn (StructureCheckRowVerdict $row): bool => $row->repeatedCount > 0)),
            'ignored' => $this->file->ignoredCount,
        ];
    }

    /** @return array<string, int> field => how many rows differ in it; a field without differences has no entry */
    public function fieldDifferences(): array
    {
        $counts = [];
        foreach ($this->rows as $row) {
            foreach ($row->differences() as $field) {
                $counts[$field->field] = ($counts[$field->field] ?? 0) + 1;
            }
        }

        return $counts;
    }
}
