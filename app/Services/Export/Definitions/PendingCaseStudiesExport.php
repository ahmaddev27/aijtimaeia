<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Models\CaseStudy;
use App\Models\User;
use App\Repositories\Contracts\PendingCaseStudyRepository;
use App\Services\CaseStudies\PendingQueueFilters;
use App\Services\CaseStudies\PendingRowPresenter;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportDefinition;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;
use Generator;

/**
 * The pending queue (FR-APR-06), oldest first like the screen. Rows are walked in batches by keyset on
 * `(created_at, id)`, never OFFSET; the name comes from each study's snapshot.
 */
final class PendingCaseStudiesExport implements ExportDefinition
{
    public const KEY = 'pending_case_studies';

    public const BATCH_SIZE = 1000;

    private const COLUMN_KEYS = ['number', 'name', 'governorate', 'amount', 'currency', 'creator', 'created_on'];

    public function __construct(
        private readonly PendingCaseStudyRepository $queue,
        private readonly LookupMapCache $lookups,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('pending_list.export.table');
    }

    public function fileStem(): string
    {
        return 'pending-case-studies';
    }

    public function permissions(): array
    {
        return [Permission::DisbursementsView->value, Permission::CaseStudiesExport->value];
    }

    public function supportsPdf(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return PendingQueueFilters::rules();
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return $this->forFilters(PendingQueueFilters::fromInput($input));
    }

    public function forFilters(PendingQueueFilters $filters): ExportCriteria
    {
        return new ExportCriteria(query: $filters);
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values((array) __('pending_list.export.columns'));
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::COLUMN_KEYS;
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    public function filterLines(ExportCriteria $criteria): array
    {
        $filters = $this->filters($criteria);
        $lines = [__('pending_list.export.filter_oldest_first')];

        $filters->governorateId === null || $lines[] = __('pending_list.export.filter_governorate').' '.($this->lookups->governorates()[$filters->governorateId] ?? $filters->governorateId);
        $filters->currency === null || $lines[] = __('pending_list.export.filter_currency').' '.$filters->currency->label();
        $filters->createdBy === null || $lines[] = __('pending_list.export.filter_creator').' '.$filters->createdBy;
        $filters->from === null || $lines[] = __('pending_list.export.filter_from').' '.$filters->from;
        $filters->to === null || $lines[] = __('pending_list.export.filter_to').' '.$filters->to;

        return $lines;
    }

    /** Filter keys only, never their values. */
    public function auditFilters(ExportCriteria $criteria): array
    {
        return array_map(fn (mixed $value): bool => true, $this->filters($criteria)->toQuery());
    }

    /** @return Generator<int, list<scalar|null>> */
    public function rows(ExportCriteria $criteria): iterable
    {
        $filters = $this->filters($criteria);
        $after = null;

        do {
            $batch = $this->queue->batchAfter($filters, $after, self::BATCH_SIZE);

            foreach ($batch as $study) {
                yield $this->row($study);
                $after = [(string) $study->getRawOriginal('created_at'), (int) $study->id];
            }
        } while ($batch->count() === self::BATCH_SIZE);
    }

    public function count(ExportCriteria $criteria): int
    {
        return $this->queue->count($this->filters($criteria));
    }

    /** @return list<scalar|null> money is two cells: amount, currency */
    private function row(CaseStudy $study): array
    {
        return [
            PendingRowPresenter::number($study),
            (string) (((array) $study->person_snapshot)['full_name'] ?? ''),
            $study->governorate_id === null ? null : ($this->lookups->governorates()[$study->governorate_id] ?? null),
            (string) $study->amount,
            $study->currency->label(),
            $study->creator?->name,
            BusinessTime::fromUtc($study->created_at)->format('d-m-Y'),
        ];
    }

    private function filters(ExportCriteria $criteria): PendingQueueFilters
    {
        /** @var PendingQueueFilters */
        return $criteria->query;
    }
}
