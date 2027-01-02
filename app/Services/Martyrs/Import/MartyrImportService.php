<?php

namespace App\Services\Martyrs\Import;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\LookupType;
use App\Repositories\Contracts\LookupRepository;
use App\Repositories\Contracts\MartyrRepository;
use App\Services\Audit\AuditLogger;
use App\Services\SheetCheck\RawSheet;
use App\Support\ArabicNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Imports one list of martyrs (martyrs:import). A dry run reads, plans and counts; a real run plans and writes in one
 * transaction, so a failure leaves nothing behind.
 */
final class MartyrImportService
{
    private const LOCK = 'martyrs-import';

    public function __construct(
        private readonly MartyrSheetReader $reader,
        private readonly MartyrColumnsDetector $detector,
        private readonly MartyrRowMapper $mapper,
        private readonly MartyrImportPlanner $planner,
        private readonly MartyrRepository $martyrs,
        private readonly LookupRepository $lookups,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws MartyrImportException */
    public function run(MartyrImportOptions $options): MartyrImportReport
    {
        $governorates = $this->governorates($options->governorateId);
        $lock = Cache::lock(self::LOCK, (int) config('import.lock_seconds'));
        $lock->get() || throw MartyrImportException::locked();

        try {
            $report = new MartyrImportReport($options->dryRun);
            $rows = $this->rows($this->reader->read($options->path), $options, $governorates, $report);

            $options->dryRun ? $this->plan($rows, $report) : $this->apply($rows, $report);

            return $report;
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, int> normalized name => id
     */
    private function governorates(?int $chosen): array
    {
        $governorates = [];
        foreach ($this->lookups->options(LookupType::Governorate) as $governorate) {
            $governorates[ArabicNormalizer::forSearch($governorate->getAttribute('name'))] = (int) $governorate->getKey();
        }

        $chosen === null || in_array($chosen, $governorates, true) || throw MartyrImportException::unknownGovernorate();

        return $governorates;
    }

    /**
     * @param  array<string, int>  $governorates
     * @return list<MartyrImportRow>
     */
    private function rows(RawSheet $sheet, MartyrImportOptions $options, array $governorates, MartyrImportReport $report): array
    {
        $columns = $this->detector->detect($sheet);
        $rows = [];

        foreach ($sheet->rows as $number => $cells) {
            if ($number <= $columns->headerRow) {
                continue;
            }

            $report->add('rows');
            $serial = $this->serial($cells[0] ?? null);
            if ($options->maxSerial !== null && ($serial === null || $serial > $options->maxSerial)) {
                $report->add('over_limit');

                continue;
            }

            $ref = $serial === null ? 'r'.$number : (string) $serial;
            $row = $this->mapper->map($ref, $cells, $columns, $governorates, $options->governorateId);
            $row === null ? $report->add('without_name', $ref) : $rows[] = $row;
        }

        return $rows;
    }

    private function serial(mixed $cell): ?int
    {
        $text = MartyrValueParser::text($cell);

        return preg_match('/^\d{1,6}$/', $text) === 1 ? (int) $text : null;
    }

    /**
     * @param  list<MartyrImportRow>  $rows
     * @return list<MartyrImportRow>
     */
    private function plan(array $rows, MartyrImportReport $report): array
    {
        $ids = array_values(array_filter(array_map(fn (MartyrImportRow $row): ?string => $row->nationalId(), $rows)));
        $names = array_map(fn (MartyrImportRow $row): string => $row->attributes['search_name'], array_filter(
            $rows,
            fn (MartyrImportRow $row): bool => $row->nationalId() === null,
        ));

        return $this->planner->plan(
            $rows,
            $this->martyrs->existingNationalIds($ids),
            $this->martyrs->existingNameKeys(array_values(array_unique($names))),
            $report,
        );
    }

    /** @param  list<MartyrImportRow>  $rows */
    private function apply(array $rows, MartyrImportReport $report): void
    {
        DB::transaction(function () use ($rows, $report): void {
            foreach ($this->plan($rows, $report) as $row) {
                $this->martyrs->create($row->attributes);
            }

            $this->audit->event(AuditLogName::Martyr, AuditEvent::Imported, null, $report->counters());
        });
    }
}
