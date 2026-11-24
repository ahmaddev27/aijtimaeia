<?php

namespace App\Services\Export;

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\PersonSource;
use App\Exceptions\ExportLimitReached;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\PersonSearchCriteria;
use Carbon\CarbonImmutable;
use Closure;
use Generator;

/**
 * Streams every person a search matches to Excel (FR-EXP-01): the search page's criteria and visible columns,
 * read in batches of 1000 by `id` (keyset, never OFFSET), so the rows come out in `id` order whatever the page's
 * sort. Names come from the cached lookup maps. Nothing is written under storage/ (FR-EXP-05).
 */
class PersonExportService
{
    public const BATCH_SIZE = 1000;

    private const TABLE = 'persons';

    public function __construct(
        private readonly PersonSearchRepository $people,
        private readonly LookupMapCache $lookups,
        private readonly ExcelStreamWriter $writer,
        private readonly ExportConcurrencyGuard $guard,
        private readonly AuditLogger $logger,
    ) {}

    /**
     * Takes the user's lock and a system slot now, so a refusal is answered (and logged) before the response
     * starts, and returns the stream callback that releases them when it ends, also when it throws.
     *
     * @param  mixed  $visibleColumns  the user's visible column keys; null or empty means the defaults
     * @return Closure(): mixed
     *
     * @throws ExportLimitReached
     */
    public function prepare(PersonSearchCriteria $criteria, mixed $visibleColumns, int $userId, string $exporter): Closure
    {
        $columns = PersonExportColumns::for($visibleColumns, $this->lookups);

        try {
            return $this->guard->guarded($userId, fn () => $this->stream($criteria, $columns, $exporter, 'php://output'));
        } catch (ExportLimitReached $refused) {
            $this->logger->exportRefused(self::TABLE, $this->auditFilters($criteria), $refused->reason, $this->details($columns));

            throw $refused;
        }
    }

    /** Writes the sheet to $output and logs the finished export; returns the data rows written. */
    public function stream(PersonSearchCriteria $criteria, PersonExportColumns $columns, string $exporter, string $output): int
    {
        $rows = $this->writer->write(
            $output,
            __('export.persons_title'),
            $this->filterLines($criteria),
            $exporter,
            CarbonImmutable::now(),
            $columns->headings(),
            $this->rows($criteria, $columns),
            $columns->textColumns(),
        );
        $this->logger->exported(self::TABLE, $this->auditFilters($criteria), $rows, $this->details($columns));

        return $rows;
    }

    /** @return Generator<int, list<scalar|null>> */
    private function rows(PersonSearchCriteria $criteria, PersonExportColumns $columns): Generator
    {
        $afterId = 0;

        do {
            $batch = $this->people->exportBatch($criteria, $afterId, self::BATCH_SIZE);

            foreach ($batch as $person) {
                yield $columns->row($person);
                $afterId = $person->id;
            }
        } while (count($batch) === self::BATCH_SIZE);
    }

    /**
     * Filter keys for the audit entry; the free text is kept as itself only so the logger can store its length.
     *
     * @return array<string, mixed>
     */
    private function auditFilters(PersonSearchCriteria $criteria): array
    {
        $filters = array_map(fn (mixed $value): bool => true, $criteria->filters->toArray());

        return ($criteria->query->value !== '' ? ['q' => $criteria->query->value] : []) + $filters;
    }

    /** @return array<string, mixed> */
    private function details(PersonExportColumns $columns): array
    {
        return ['type' => self::TABLE, 'format' => 'xlsx', 'columns' => $columns->keys];
    }

    /** @return list<string> one line per filter in use, as shown in the sheet header */
    private function filterLines(PersonSearchCriteria $criteria): array
    {
        $lines = [];
        if ($criteria->query->value !== '') {
            $lines[] = __('export.person_filters.q').' '.$criteria->query->value;
        }
        foreach ($criteria->filters->toArray() as $key => $value) {
            $lines[] = __("export.person_filters.$key").' '.$this->filterValue($key, $value);
        }

        return $lines;
    }

    private function filterValue(string $key, mixed $value): string
    {
        return match ($key) {
            'governorate_id' => $this->lookups->governorates()[$value] ?? (string) $value,
            'sector_id' => $this->lookups->sectors()[$value][0] ?? (string) $value,
            'region_id' => $this->lookups->regions()[$value][0] ?? (string) $value,
            'org_task_id' => $this->lookups->orgTasks()[$value] ?? (string) $value,
            'committee_id' => $this->lookups->committees()[$value] ?? (string) $value,
            'gender' => Gender::from($value)->label(),
            'id_status' => IdStatus::from($value)->label(),
            'source' => PersonSource::from($value)->label(),
            default => (string) __($value ? 'export.yes' : 'export.no'),
        };
    }
}
