<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\DataReviewResolution;
use App\Enums\DataReviewStatus;
use App\Exceptions\ExportLimitReached;
use App\Models\DataReview;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\DataReview\DataReviewFilters;
use App\Services\Export\Definitions\DataReviewsExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Support\DataVersion;
use Closure;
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
        private readonly AuditLogger $audit,
        private readonly ExportManager $exports,
        private readonly DataReviewsExport $export,
    ) {}

    /** @return LengthAwarePaginator<int, DataReview> */
    public function list(DataReviewFilters $filters): LengthAwarePaginator
    {
        return $this->reviews->paginate($filters);
    }

    /**
     * The export as a stream callback that already holds the user's lock and a system slot (FR-EXP-04).
     *
     * @return Closure(): mixed
     *
     * @throws ExportLimitReached
     */
    public function guardedExport(DataReviewFilters $filters, int $userId): Closure
    {
        return $this->exports->prepare(
            $this->export,
            ExportFormat::Xlsx,
            $this->export->forFilters($filters),
            ExportActor::trusted($userId),
        )->stream;
    }

    /** @throws ValidationException when the item is closed already, has no person, or the value is refused */
    public function resolve(int $id, DataReviewResolution $resolution, ?string $value, ?string $note, int $userId): DataReview
    {
        $review = DB::transaction(function () use ($id, $resolution, $value, $note, $userId): DataReview {
            $review = $this->reviews->lockById($id);
            $this->assertResolvable($review, $resolution);

            // Applying a value updates the person, which already bumps the data version; without one the closed
            // review still leaves the «بحاجة مراجعة» people, so the cached list and dashboard count need one bump.
            $resolution->appliesValue()
                ? $this->applyValue($review, $resolution, $value)
                : DataVersion::bumpAfterCommit();

            return $this->close($review, $resolution, $note, $userId);
        });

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
        $person->trashed() && throw ValidationException::withMessages(['resolution' => __('data_reviews.errors.person_deleted')]);

        try {
            $this->people->update($person, $this->fields->attributes($person, $review->field, $text));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['value' => (string) collect($e->errors())->flatten()->first()]);
        }
    }

    private function close(DataReview $review, DataReviewResolution $resolution, ?string $note, int $userId): DataReview
    {
        $closed = $this->reviews->update($review, [
            'status' => $resolution->resultingStatus(),
            'resolution' => $resolution->value,
            'resolution_note' => $note === null || trim($note) === '' ? null : trim($note),
            'resolved_by' => $userId,
            'resolved_at' => now(),
        ]);
        $this->audit->event(AuditLogName::DataReview, AuditEvent::Resolved, $closed, [
            'resolution' => $resolution->value,
            'status' => $resolution->resultingStatus()->value,
            'person_id' => $closed->person_id,
        ]);

        return $closed;
    }
}
