<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\DataReviewResolution;
use App\Enums\DataReviewStatus;
use App\Models\DataReview;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\DataReview\DataReviewFilters;
use App\Services\Export\ExcelStreamWriter;
use App\Support\DataVersion;
use Carbon\CarbonImmutable;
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
        private readonly ExcelStreamWriter $writer,
    ) {}

    /** @return LengthAwarePaginator<int, DataReview> */
    public function list(DataReviewFilters $filters): LengthAwarePaginator
    {
        return $this->reviews->paginate($filters);
    }

    /** Streams the filtered list as .xlsx to $output, then records the export in the audit trail. */
    public function export(DataReviewFilters $filters, string $exporter, string $output = 'php://output'): int
    {
        $count = $this->writer->write(
            $output,
            __('data_reviews.export.table'),
            $this->filterLines($filters),
            $exporter,
            CarbonImmutable::now(),
            __('data_reviews.export.columns'),
            $this->exportRows($filters),
        );
        $this->audit->exported('data_reviews', $filters->toQuery(), $count);

        return $count;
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

    /** @return \Generator<int, list<string|int|null>> */
    private function exportRows(DataReviewFilters $filters): \Generator
    {
        foreach ($this->reviews->cursor($filters) as $review) {
            yield [
                $review->id, $review->type->label(), $review->status->label(),
                $review->field === null ? null : __('data_reviews.fields.'.$review->field),
                $review->existing_value, $review->incoming_value,
                $review->existing_source?->label(), $review->incoming_source?->label(),
                $review->person?->full_name,
                $review->resolution === null ? null : DataReviewResolution::tryFrom($review->resolution)?->label(),
            ];
        }
    }

    /** @return list<string> */
    private function filterLines(DataReviewFilters $filters): array
    {
        $lines = [__('data_reviews.export.filter_status').' '.$filters->status->label()];
        $filters->type === null || $lines[] = __('data_reviews.export.filter_type').' '.$filters->type->label();
        $filters->field === null || $lines[] = __('data_reviews.export.filter_field').' '.__('data_reviews.fields.'.$filters->field);

        return $lines;
    }
}
