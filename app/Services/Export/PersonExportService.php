<?php

namespace App\Services\Export;

use App\Exceptions\ExportLimitReached;
use App\Services\Export\Definitions\PersonsExport;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\PersonSearchCriteria;
use Closure;

/**
 * Streams every person a search matches to Excel (FR-EXP-01) through the export engine: the search page's criteria
 * and visible columns go to the `persons` definition, the manager does the lock, the writing and the audit.
 */
class PersonExportService
{
    public const BATCH_SIZE = PersonsExport::BATCH_SIZE;

    public function __construct(
        private readonly ExportManager $exports,
        private readonly PersonsExport $definition,
        private readonly LookupMapCache $lookups,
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

        return $this->exports->prepare(
            $this->definition,
            ExportFormat::Xlsx,
            $this->definition->forSearch($criteria, $columns),
            ExportActor::trusted($userId, $exporter),
        )->stream;
    }

    /** Writes the sheet to $output and logs the finished export; returns the data rows written. */
    public function stream(PersonSearchCriteria $criteria, PersonExportColumns $columns, string $exporter, string $output): int
    {
        return $this->exports->write(
            $this->definition,
            ExportFormat::Xlsx,
            $this->definition->forSearch($criteria, $columns),
            $exporter,
            $output,
        );
    }
}
