<?php

namespace App\Services;

use App\Enums\DataReviewResolution;
use App\Enums\DataReviewStatus;
use App\Models\DataReview;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\DataReview\DataReviewFilters;
use App\Support\DataVersion;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Resolving a review item (FR-IMP-10): the person, the item and the audit entry change in one transaction,
 * and the data version goes up after the commit only when a value was written.
 */
class DataReviewService
{
    public function __construct(
        private readonly DataReviewRepository $reviews,
        private readonly PersonRepository $persons,
        private readonly PersonService $people,
        private readonly DataReviewFieldService $fields,
    ) {}

    public function list(DataReviewFilters $filters): LengthAwarePaginator
    {
        return $this->reviews->paginate($filters);
    }

    /** @throws ValidationException when the item is closed already, has no person, or the value is refused */
    public function resolve(int $id, DataReviewResolution $resolution, ?string $value, ?string $note, int $userId): DataReview
    {
        $applied = false;

        $review = DB::transaction(function () use ($id, $resolution, $value, $note, $userId, &$applied): DataReview {
            $review = $this->reviews->lockById($id);
            $this->assertResolvable($review, $resolution);

            $applied = $resolution->appliesValue();
            $applied && $this->applyValue($review, $resolution, $value);

            return $this->close($review, $resolution, $note, $userId);
        });

        $applied && DB::afterCommit(fn () => DataVersion::bump());

        return $review;
    }

    private function assertResolvable(DataReview $review, DataReviewResolution $resolution): void
    {
        if ($review->status !== DataReviewStatus::Open) {
            throw ValidationException::withMessages(['resolution' => __('data_reviews.errors.already_closed')]);
        }

        if ($review->person_id === null && $resolution !== DataReviewResolution::Dismissed) {
            throw ValidationException::withMessages(['resolution' => __('data_reviews.errors.no_person')]);
        }
    }

    private function applyValue(DataReview $review, DataReviewResolution $resolution, ?string $manual): void
    {
        $text = trim((string) ($resolution === DataReviewResolution::UseIncoming ? $review->incoming_value : $manual));

        if ($text === '') {
            $message = $resolution === DataReviewResolution::UseIncoming ? 'value_missing' : 'value_required';

            throw ValidationException::withMessages(['value' => __('data_reviews.errors.'.$message)]);
        }

        $person = $this->persons->lockById((int) $review->person_id);

        try {
            $this->people->update($person, $this->fields->attributes($person, $review->field, $text));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['value' => (string) collect($e->errors())->flatten()->first()]);
        }
    }

    private function close(DataReview $review, DataReviewResolution $resolution, ?string $note, int $userId): DataReview
    {
        return $this->reviews->update($review, [
            'status' => $resolution->resultingStatus(),
            'resolution' => $resolution->value,
            'resolution_note' => $note === null || trim($note) === '' ? null : trim($note),
            'resolved_by' => $userId,
            'resolved_at' => now(),
        ]);
    }
}
