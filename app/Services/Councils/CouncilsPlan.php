<?php

namespace App\Services\Councils;

/** The decision for every row that is written, and the report of the run. */
final readonly class CouncilsPlan
{
    /** @param  list<RowPlan>  $rows */
    public function __construct(public array $rows, public CouncilsReport $report) {}

    /** False when a second run finds everything already in place: then nothing is written, not even a run row. */
    public function hasWork(): bool
    {
        foreach ($this->rows as $row) {
            if ($row->changesAnything()) {
                return true;
            }
        }

        return false;
    }
}
