<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Services\Export\DedicatedRouteExport;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Export\StructureCells;
use App\Services\Lookups\LookupMapCache;
use App\Support\OutgoingNumber;

/**
 * One batch (كشف) of the humanitarian-cases section as Excel: serial, name, national id, the governorate, sector, region and task columns (the last three always empty: the
 * people are outside the registry), family size, amount and
 * currency in two cells, outgoing number. Served by its own route, which checks the batch's governorate; the
 * criteria carry only the batch id. Rows come from the frozen person data of each request.
 */
final class ExternalCaseBatchExport extends ExcelOnlyDefinition implements DedicatedRouteExport
{
    public const KEY = 'external_case_batch';

    private const KEYS = ['serial', 'full_name', 'national_id', 'governorate', 'sector', 'region', 'task', 'family_size', 'amount', 'currency', 'outgoing_number'];

    /** The national id, by position in KEYS: kept as text so a leading zero stays. */
    private const TEXT_COLUMNS = [2];

    public function __construct(
        private readonly ExternalCaseRepository $cases,
        private readonly LookupMapCache $lookups,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('external_cases.batch.export_title');
    }

    public function fileStem(): string
    {
        return 'external-case-batch';
    }

    public function permissions(): array
    {
        return [Permission::ExternalCasesExport->value];
    }

    public function rules(): array
    {
        return [];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return self::forBatch((int) ($input['batch_id'] ?? 0));
    }

    public static function forBatch(int $batchId): ExportCriteria
    {
        return new ExportCriteria(['batch_id' => $batchId], $batchId);
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values($this->columnHeadings());
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::KEYS;
    }

    public function columnHeadings(): array
    {
        return array_combine(self::KEYS, array_map(fn (string $key): string => (string) __('external_cases.batch.columns.'.$key), self::KEYS));
    }

    public function filterLabels(): array
    {
        return (array) __('external_cases.batch.filters');
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return self::TEXT_COLUMNS;
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return ['batch_id' => $criteria->query];
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        $governorates = $this->lookups->governorates();

        foreach ($this->cases->ofBatch((int) $criteria->query)->values() as $index => $case) {
            yield $this->row($case, $index + 1, $governorates);
        }
    }

    /**
     * @param  array<int, string>  $governorates
     * @return list<scalar|null>
     */
    private function row(ExternalCase $case, int $serial, array $governorates): array
    {
        $snapshot = (array) $case->person_snapshot;

        return [
            $serial, $snapshot['full_name'] ?? null, $snapshot['national_id'] ?? null,
            ...StructureCells::governorateOnly($governorates[$case->governorate_id] ?? null),
            $case->family_size,
            $case->amount === null ? null : (float) $case->amount, $case->currency?->label(), (new OutgoingNumber($case->outgoing_number, $case->outgoing_year))->display(),
        ];
    }
}
