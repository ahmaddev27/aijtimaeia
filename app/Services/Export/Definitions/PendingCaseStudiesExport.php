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
use App\Services\Export\StructureCells;
use App\Support\BusinessTime;
use Generator;

/**
 * The pending queue (FR-APR-06), oldest first like the screen. Rows are walked in batches by keyset on
 * `(created_at, id)`, never OFFSET; the name comes from each study's snapshot, the
 * governorate, sector, region and task from StructureCells (one `whereIn` for the people of a batch).
 */
final class PendingCaseStudiesExport implements ExportDefinition
{
    public const KEY = 'pending_case_studies';

    public const BATCH_SIZE = 1000;

    private const COLUMN_KEYS = ['number', 'name', 'proposed', 'governorate', 'sector', 'region', 'task', 'creator', 'created_on'];

    public function __construct(
        private readonly PendingCaseStudyRepository $queue,
        private readonly StructureCells $structure,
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

    /** @return array<string, string> every column key the definition can write, with its Arabic heading */
    public function columnHeadings(): array
    {
        return array_combine(self::COLUMN_KEYS, array_values((array) __('pending_list.export.columns')));
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    /** @return array<string, string> the Arabic name of every filter this table can use, the one the filter screen already shows */
    public function filterLabels(): array
    {
        return (array) __('pending_list.attributes');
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

            $structure = $this->structure->forStudies($batch->values()->all());

            foreach ($batch->values() as $index => $study) {
                yield $this->row($study, $structure[$index]);
                $after = [(string) $study->getRawOriginal('created_at'), (int) $study->id];
            }
        } while ($batch->count() === self::BATCH_SIZE);
    }

    public function count(ExportCriteria $criteria): int
    {
        return $this->queue->count($this->filters($criteria));
    }

    /**
     * @param  list<string|null>  $structure  governorate, sector, region, task
     * @return list<scalar|null>
     */
    private function row(CaseStudy $study, array $structure): array
    {
        return [
            PendingRowPresenter::number($study),
            PendingRowPresenter::personName($study),
            PendingRowPresenter::proposed($study),
            ...$structure,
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
