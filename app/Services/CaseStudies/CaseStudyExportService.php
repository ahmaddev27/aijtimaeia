<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Exceptions\ExportLimitReached;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Export\ExcelStreamWriter;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Lookups\LookupMapCache;
use Carbon\CarbonImmutable;
use Closure;
use Generator;

/**
 * Streams the studies a list filter matches to Excel (FR-CS-08), through the shared writer and the export lock.
 *
 * It takes the same filters as the screen (CaseStudyListFilters), so the pending list of wave 13 can reuse it with
 * its own filters. Rows are read in id order in chunks of BATCH_SIZE; names come from two `whereIn` queries per
 * chunk. Amount and currency are separate columns and amounts are never added together. Nothing is written to storage/.
 */
class CaseStudyExportService
{
    public const BATCH_SIZE = 1000;

    private const TABLE = 'case_studies';

    public function __construct(
        private readonly CaseStudyListRepository $studies,
        private readonly CaseStudyListRows $rows,
        private readonly LookupMapCache $lookups,
        private readonly ExcelStreamWriter $writer,
        private readonly ExportConcurrencyGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Takes the user's lock and a system slot now, so a refusal is answered before the response starts,
     * and returns the stream callback that releases them when it ends, also when it throws.
     *
     * @return Closure(): mixed
     */
    public function prepare(CaseStudyListFilters $filters, int $userId, string $exporter): Closure
    {
        try {
            return $this->guard->guarded($userId, fn (): int => $this->stream($filters, $exporter, 'php://output'));
        } catch (ExportLimitReached $refused) {
            $this->audit->exportRefused(self::TABLE, array_map(fn (): bool => true, $filters->used()), $refused->reason);

            throw $refused;
        }
    }

    /** Writes the sheet to $output and logs the export (filter keys only); returns the data rows written. */
    public function stream(CaseStudyListFilters $filters, string $exporter, string $output): int
    {
        $count = $this->writer->write(
            $output,
            __('case_studies.export_title'),
            $this->filterLines($filters),
            $exporter,
            CarbonImmutable::now(),
            array_values(__('case_studies.columns')),
            $this->exportRows($filters),
        );
        $this->audit->exported(self::TABLE, array_map(fn (): bool => true, $filters->used()), $count);

        return $count;
    }

    /** @return Generator<int, list<scalar|null>> */
    private function exportRows(CaseStudyListFilters $filters): Generator
    {
        foreach ($this->studies->stream($filters, self::BATCH_SIZE)->chunk(self::BATCH_SIZE) as $chunk) {
            foreach ($this->rows->present($chunk->all()) as $row) {
                yield [
                    $row['number'],
                    $row['letter_date'],
                    $row['person_name'],
                    $row['governorate'],
                    (float) $row['amount'],
                    $row['currency_label'],
                    $row['status']['label'],
                    $row['creator'],
                    $row['created_at'],
                ];
            }
        }
    }

    /** @return list<string> one line per filter in use, as printed in the sheet header */
    private function filterLines(CaseStudyListFilters $filters): array
    {
        $lines = [];

        foreach ($filters->used() as $key => $value) {
            $lines[] = __("case_studies.filter_lines.$key").' '.$this->filterValue($key, $value);
        }

        return $lines;
    }

    private function filterValue(string $key, string|int $value): string
    {
        return match ($key) {
            'status' => CaseStudyStatus::from((string) $value)->label(),
            'currency' => Currency::from((string) $value)->label(),
            'governorate_id' => $this->lookups->governorates()[$value] ?? (string) $value,
            'creator_id' => $this->studies->creatorNames([(int) $value])[(int) $value] ?? (string) $value,
            default => (string) $value,
        };
    }
}
