<?php

namespace App\Services\Councils;

use App\Enums\RoleSource;
use App\Services\Import\ReviewDraft;

/** What every review of one run shares, so a review row is built from the few things that differ. */
final readonly class ReviewContext
{
    /** @param  array<int, int>  $recordIds  row number => source_records.id */
    public function __construct(
        private int $runId,
        private string $sheet,
        private RoleSource $source,
        private array $recordIds,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function make(PlannedReview $review, RowPlan $row): array
    {
        $personId = (int) $row->person?->id;
        $incomingValue = ReviewDraft::clip($review->incoming);
        $now = now();

        return [
            'type' => $review->type->value, 'status' => 'open', 'person_id' => $personId, 'field' => $review->field,
            'existing_value' => ReviewDraft::clip($review->existing), 'incoming_value' => $incomingValue,
            'incoming_source' => $this->source->value, 'import_run_id' => $this->runId,
            'source_record_id' => $this->recordIds[$row->row->rowNumber] ?? null,
            'review_key' => sha1(implode('|', [$review->type->value, $personId, $this->source->value, $this->sheet, $row->row->rowNumber, $review->field, $incomingValue ?? ''])),
            'created_at' => $now, 'updated_at' => $now,
        ];
    }
}
