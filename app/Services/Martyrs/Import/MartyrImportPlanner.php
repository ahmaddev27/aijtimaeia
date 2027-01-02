<?php

namespace App\Services\Martyrs\Import;

/**
 * Decides which rows become records. A stored record is never overwritten: an id already stored is skipped, and a row
 * without an id is skipped when the same name is already there in the same governorate, so a second run adds nothing.
 */
final class MartyrImportPlanner
{
    /**
     * @param  list<MartyrImportRow>  $rows
     * @param  list<string>  $storedIds
     * @param  list<string>  $storedNameKeys  "search_name|governorate_id"
     * @return list<MartyrImportRow> the rows to create
     */
    public function plan(array $rows, array $storedIds, array $storedNameKeys, MartyrImportReport $report): array
    {
        $stored = array_fill_keys($storedIds, true);
        $taken = [];
        $names = array_fill_keys($storedNameKeys, true);
        $planned = [];

        foreach ($rows as $row) {
            $skip = $this->skipReason($row, $stored, $taken, $names);
            if ($skip !== null) {
                $report->add($skip, $row->ref);

                continue;
            }

            $row->nationalId() === null || $taken[$row->nationalId()] = true;
            $names[$row->nameKey()] = true;
            $planned[] = $row;
            $this->count($row, $report);
        }

        return $planned;
    }

    /**
     * @param  array<array-key, true>  $stored
     * @param  array<array-key, true>  $taken
     * @param  array<string, true>  $names
     */
    private function skipReason(MartyrImportRow $row, array $stored, array $taken, array $names): ?string
    {
        $id = $row->nationalId();

        return match (true) {
            $id === null => isset($names[$row->nameKey()]) ? 'skipped_same_name' : null,
            isset($stored[$id]) => 'skipped_existing_id',
            isset($taken[$id]) => 'skipped_repeated_id',
            default => null,
        };
    }

    private function count(MartyrImportRow $row, MartyrImportReport $report): void
    {
        $report->add('created', $row->ref);
        $row->nationalId() !== null || $report->add('created_without_id', $row->ref);

        foreach ($row->warnings as $warning) {
            $report->add($warning, $row->ref);
        }
    }
}
