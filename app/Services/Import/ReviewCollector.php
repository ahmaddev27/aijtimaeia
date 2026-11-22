<?php

namespace App\Services\Import;

/**
 * Keeps one review per key: a review seen before, in this run or an earlier one, is not created again.
 */
final class ReviewCollector
{
    public function __construct(
        private readonly ImportState $state,
        private readonly ImportReport $report,
    ) {}

    public function add(ChangeSet $set, ReviewDraft $draft): void
    {
        $key = $draft->key($draft->person->ref ?? 0);

        if (isset($this->state->existingReviewKeys[$key])) {
            return;
        }

        $this->state->existingReviewKeys[$key] = true;
        $this->report->review($draft->type);
        $set->reviews[] = $draft;
    }
}
