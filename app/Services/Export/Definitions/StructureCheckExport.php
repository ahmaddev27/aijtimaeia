<?php

namespace App\Services\Export\Definitions;

use App\Enums\Permission;
use App\Enums\StructureCheckStatus;
use App\Models\User;
use App\Services\Export\DedicatedRouteExport;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportSheet;
use App\Services\Export\WorkbookDefinition;
use App\Services\StructureCheck\StructureCheckFieldVerdict;
use App\Services\StructureCheck\StructureCheckPresenter;
use App\Services\StructureCheck\StructureCheckResult;
use App\Services\StructureCheck\StructureCheckRowVerdict;
use Generator;

/**
 * The report of one structure check: the summary, every row, one line per differing value, the rows not in the
 * structure, and (only when there are such rows) those that need a choice and the repeated ones. The rows come from
 * the finished check in `ExportCriteria::query`, so only the route of the module can serve it.
 */
class StructureCheckExport extends ExcelOnlyDefinition implements DedicatedRouteExport, WorkbookDefinition
{
    public const KEY = 'structure_check';

    /** The audit counts rows, while the sheet of differences has one line per differing value. */
    private int $differingRows = 0;

    /** The values that get three columns on the sheet of all rows: file, structure, result. */
    private const COMPARED = ['governorate', 'sector', 'region', 'org_task', 'phone_primary', 'phone_secondary', 'gender'];

    private const SUMMARY_KEYS = ['item', 'count'];

    private const ROW_KEYS = ['row', 'file_name', 'registry_name', 'file_id', 'registry_id', 'id_check', 'name_check', 'status'];

    private const DIFFERENCE_KEYS = ['row', 'file_name', 'field', 'file_value', 'registry_value'];

    private const MISSING_KEYS = ['row', 'file_name', 'file_id', 'id_check', 'governorate', 'sector', 'region', 'org_task', 'phone_primary'];

    private const CHOICE_KEYS = ['row', 'file_name', 'file_id', 'reason', 'candidates'];

    private const REPEATED_KEYS = ['row', 'file_name', 'file_id', 'status', 'repeated_rows'];

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('structure_check.export.title');
    }

    public function fileStem(): string
    {
        return 'structure-check';
    }

    public function permissions(): array
    {
        return [Permission::PersonsView->value, Permission::PersonsExport->value];
    }

    public function rules(): array
    {
        return [];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return new ExportCriteria;
    }

    public function columns(ExportCriteria $criteria): array
    {
        return $this->headings(self::SUMMARY_KEYS);
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::SUMMARY_KEYS;
    }

    public function columnHeadings(): array
    {
        $keys = array_values(array_unique([
            ...self::SUMMARY_KEYS, ...self::ROW_KEYS, ...self::DIFFERENCE_KEYS, ...self::MISSING_KEYS,
            ...self::CHOICE_KEYS, ...self::REPEATED_KEYS,
        ]));

        return array_combine($keys, $this->headings($keys));
    }

    public function filterLabels(): array
    {
        return [];
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return [];
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return [];
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        return $this->summaryRows($this->result($criteria));
    }

    public function sheets(ExportCriteria $criteria): array
    {
        $result = $this->result($criteria);
        $this->differingRows = $result->summary()['differs'];
        $missing = $this->withStatus($result, StructureCheckStatus::NotInStructure);
        $choice = $this->withStatus($result, StructureCheckStatus::NeedsChoice);
        $repeated = array_values(array_filter($result->rows, fn (StructureCheckRowVerdict $row): bool => $row->repeatedCount > 0));

        $sheets = [
            $this->sheet('summary', self::SUMMARY_KEYS, $this->summaryRows($result)),
            $this->allRows($result),
            $this->sheet('differences', self::DIFFERENCE_KEYS, $this->differenceRows($result), [3, 4]),
            $this->sheet('missing', self::MISSING_KEYS, $this->missingRows($missing), [2, 8]),
        ];
        if ($choice !== []) {
            $sheets[] = $this->sheet('choose', self::CHOICE_KEYS, $this->choiceRows($choice, $result), [2]);
        }
        if ($repeated !== []) {
            $sheets[] = $this->sheet('repeated', self::REPEATED_KEYS, $this->repeatedRows($repeated), [2]);
        }

        return $sheets;
    }

    public function auditDetails(array $counts): array
    {
        return [
            'type' => self::KEY,
            'format' => 'xlsx',
            'differs' => $this->differingRows,
            'missing' => $counts['missing'] ?? 0,
            'choose' => $counts['choose'] ?? 0,
            'repeated' => $counts['repeated'] ?? 0,
        ];
    }

    /**
     * @param  list<string>  $keys
     * @param  iterable<list<scalar|null>>  $rows
     * @param  list<int>  $textColumns
     */
    private function sheet(string $key, array $keys, iterable $rows, array $textColumns = []): ExportSheet
    {
        return new ExportSheet($key, (string) __("structure_check.export.sheets.$key"), $this->headings($keys), $keys, $rows, $textColumns);
    }

    /** Every row: the identity first, then three columns for each compared value. */
    private function allRows(StructureCheckResult $result): ExportSheet
    {
        $keys = self::ROW_KEYS;
        $headings = $this->headings(self::ROW_KEYS);
        $textColumns = [3, 4];

        foreach (self::COMPARED as $field) {
            if (str_starts_with($field, 'phone')) {
                array_push($textColumns, count($keys), count($keys) + 1);
            }
            foreach (['file', 'registry', 'result'] as $side) {
                $keys[] = "{$field}_{$side}";
                $headings[] = (string) __("structure_check.export.sides.$side", ['field' => StructureCheckPresenter::fieldLabel($field)]);
            }
        }
        $keys[] = 'repeated_rows';
        $headings[] = $this->headings(['repeated_rows'])[0];

        return new ExportSheet('all', (string) __('structure_check.export.sheets.all'), $headings, $keys, $this->fullRows($result), $textColumns);
    }

    private function result(ExportCriteria $criteria): StructureCheckResult
    {
        assert($criteria->query instanceof StructureCheckResult);

        return $criteria->query;
    }

    /** @return list<StructureCheckRowVerdict> */
    private function withStatus(StructureCheckResult $result, StructureCheckStatus $status): array
    {
        return array_values(array_filter($result->rows, fn (StructureCheckRowVerdict $row): bool => $row->status === $status));
    }

    /** @return Generator<int, list<scalar|null>> */
    private function summaryRows(StructureCheckResult $result): Generator
    {
        foreach ($result->summary() as $key => $count) {
            yield [(string) __("structure_check.export.summary.$key"), $count];
        }
        foreach ($result->fieldDifferences() as $field => $count) {
            yield [(string) __('structure_check.export.summary.field', ['field' => StructureCheckPresenter::fieldLabel($field)]), $count];
        }
    }

    /** @return Generator<int, list<scalar|null>> */
    private function fullRows(StructureCheckResult $result): Generator
    {
        foreach ($result->rows as $row) {
            $fields = array_column($row->fields, null, 'field');
            $cells = [
                $row->row->row, $row->row->name, $row->registryName, $row->row->idText, $row->registryId,
                $row->idState->label(), $row->nameState->label(), $row->status->label(),
            ];
            foreach (self::COMPARED as $field) {
                array_push($cells, $fields[$field]->file, $fields[$field]->registry, $fields[$field]->state->label());
            }
            $cells[] = $this->otherRows($row);

            yield $cells;
        }
    }

    /** @return Generator<int, list<scalar|null>> */
    private function differenceRows(StructureCheckResult $result): Generator
    {
        foreach ($result->rows as $row) {
            foreach ($row->differences() as $field) {
                yield [$row->row->row, $row->row->name, StructureCheckPresenter::fieldLabel($field->field), $field->file, $field->registry];
            }
        }
    }

    /**
     * @param  list<StructureCheckRowVerdict>  $rows
     * @return Generator<int, list<scalar|null>>
     */
    private function missingRows(array $rows): Generator
    {
        foreach ($rows as $row) {
            $file = array_map(fn (StructureCheckFieldVerdict $field): ?string => $field->file, array_column($row->fields, null, 'field'));

            yield [
                $row->row->row, $row->row->name, $row->row->idText, $row->idState->label(), $file['governorate'],
                $file['sector'], $file['region'], $file['org_task'], $file['phone_primary'],
            ];
        }
    }

    /**
     * @param  list<StructureCheckRowVerdict>  $rows
     * @return Generator<int, list<scalar|null>>
     */
    private function choiceRows(array $rows, StructureCheckResult $result): Generator
    {
        foreach ($rows as $row) {
            yield [$row->row->row, $row->row->name, $row->row->idText, $row->reason?->label(), $this->candidates($row, $result)];
        }
    }

    /**
     * @param  list<StructureCheckRowVerdict>  $rows
     * @return Generator<int, list<scalar|null>>
     */
    private function repeatedRows(array $rows): Generator
    {
        foreach ($rows as $row) {
            yield [$row->row->row, $row->row->name, $row->row->idText, $row->status->label(), $this->otherRows($row)];
        }
    }

    private function otherRows(StructureCheckRowVerdict $row): string
    {
        $listed = implode('، ', $row->repeatedRows);
        $left = $row->repeatedCount - count($row->repeatedRows);

        return $left > 0 ? "{$listed} +{$left}" : $listed;
    }

    private function candidates(StructureCheckRowVerdict $row, StructureCheckResult $result): string
    {
        $people = array_map(function (array $candidate) use ($result): string {
            $card = $result->cards[$candidate['person_id']];

            return implode(' - ', array_filter([$card['full_name'], $card['national_id'] ?? $card['national_id_raw']], filled(...)));
        }, $row->look['candidates'] ?? []);

        return implode(' | ', $people);
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function headings(array $keys): array
    {
        return array_map(fn (string $key): string => (string) __("structure_check.export.columns.$key"), $keys);
    }
}
