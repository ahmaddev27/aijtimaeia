<?php

namespace App\Services\Export\Definitions;

use App\Enums\ListDateBasis;
use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseListRepository;
use App\Services\Export\DedicatedRouteExport;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Export\StructureCells;
use App\Services\ExternalCases\ExternalCaseExportQuery;
use App\Services\ExternalCases\ExternalCaseListFilters;
use App\Services\ExternalCases\ExternalCaseListRows;
use Generator;
use Illuminate\Validation\Rule;

/**
 * The humanitarian cases a list filter matches, as Excel (#207). It takes the same filters as the screen and the same
 * governorate scope (ExternalCaseListRepository), so a user exports exactly what the list would show. Served by its
 * own route, which carries the password re-confirmation and the export limiter. Rows are read in id order in chunks of
 * BATCH_SIZE, with the people of a chunk named by one `whereIn`. Amount and currency are separate columns and amounts
 * are never added together. The sector, region and task columns are always empty: a humanitarian case's person
 * is outside the registry and holds none of them (#358).
 */
final class ExternalCasesExport extends ExcelOnlyDefinition implements DedicatedRouteExport
{
    public const KEY = 'external_cases';

    public const BATCH_SIZE = 1000;

    private const COLUMN_KEYS = ['number', 'letter_date', 'person_name', 'governorate', 'sector', 'region', 'task', 'amount', 'currency', 'status', 'created_at'];

    public function __construct(
        private readonly ExternalCaseListRepository $list,
        private readonly ExternalCaseListRows $rows,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('external_cases.export.title');
    }

    public function fileStem(): string
    {
        return 'external-cases';
    }

    public function permissions(): array
    {
        return [Permission::ExternalCasesExport->value];
    }

    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'date_basis' => ['nullable', Rule::in(array_column(ListDateBasis::forExternalCases(), 'value'))],
        ];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return $this->forFilters(ExternalCaseListFilters::fromInput($input), $user);
    }

    public function forFilters(ExternalCaseListFilters $filters, User $user): ExportCriteria
    {
        return new ExportCriteria(query: new ExternalCaseExportQuery($filters, $user));
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values($this->columnHeadings());
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::COLUMN_KEYS;
    }

    public function columnHeadings(): array
    {
        return (array) __('external_cases.export.columns');
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    /** @return array<string, string> the Arabic name of every filter the list can use, the one its filter bar already shows */
    public function filterLabels(): array
    {
        return (array) __('external_cases.attributes');
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return array_map(fn (): bool => true, $this->query($criteria)->filters->used());
    }

    /** @return Generator<int, list<scalar|null>> */
    public function rows(ExportCriteria $criteria): iterable
    {
        $query = $this->query($criteria);

        foreach ($this->list->stream($query->filters, $query->user, self::BATCH_SIZE)->chunk(self::BATCH_SIZE) as $chunk) {
            foreach ($this->rows->present($chunk->all()) as $row) {
                yield [
                    $row['number'],
                    $row['letter_date'],
                    $row['person_name'],
                    ...StructureCells::governorateOnly($row['governorate']),
                    $row['amount'] === null ? null : (float) $row['amount'],
                    $row['currency_label'],
                    $row['status']['label'],
                    $row['created_at'],
                ];
            }
        }
    }

    private function query(ExportCriteria $criteria): ExternalCaseExportQuery
    {
        /** @var ExternalCaseExportQuery */
        return $criteria->query;
    }
}
