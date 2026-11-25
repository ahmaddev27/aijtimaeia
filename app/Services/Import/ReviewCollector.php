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

    /** @return bool true when the review is new */
    public function add(ChangeSet $set, ReviewDraft $draft): bool
    {
        $key = $draft->key($draft->person->ref ?? 0);

        if (isset($this->state->existingReviewKeys[$key])) {
            return false;
        }

        $this->state->existingReviewKeys[$key] = true;
        $this->report->review($draft->type);
        $set->reviews[] = $draft;

        return true;
    }
}
