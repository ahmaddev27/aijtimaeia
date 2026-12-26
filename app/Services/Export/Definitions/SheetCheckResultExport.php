<?php

namespace App\Services\Export\Definitions;

use App\Enums\Currency;
use App\Enums\Permission;
use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckReason;
use App\Enums\SheetCheckStatus;
use App\Models\User;
use App\Services\Export\DedicatedRouteExport;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportSheet;
use App\Services\Export\StructureCells;
use App\Services\Export\WorkbookDefinition;
use App\Services\Lookups\LookupMapCache;
use App\Services\SheetCheck\SheetCheckPresenter;
use App\Services\SheetCheck\SheetCheckResult;
use App\Services\SheetCheck\SheetEntity;
use App\Services\SheetCheck\SheetReceipt;
use App\Services\SheetCheck\SheetRowResult;
use App\Support\Money;
use Generator;

/**
 * The result of one sheet check: who received, who did not, and (only when there are such rows) who needs a
 * confirmation, each in the order of the file. A person repeated in the file is written once. The rows come from
 * the finished check in `ExportCriteria::query`, so only the route of the module can serve it.
 */
class SheetCheckResultExport extends ExcelOnlyDefinition implements DedicatedRouteExport, WorkbookDefinition
{
    public const KEY = 'sheet_check';

    private const IDENTITY_KEYS = ['serial', 'row', 'file_name', 'registry_name', 'national_id', 'file_id', 'governorate', 'sector', 'region', 'task'];

    private const RECEIVED_KEYS = [...self::IDENTITY_KEYS, 'count', 'dates', 'amounts', 'numbers', 'types', 'notes'];

    private const NOT_RECEIVED_KEYS = [...self::IDENTITY_KEYS, 'reason', 'notes'];

    private const REVIEW_KEYS = ['serial', 'row', 'file_name', 'file_id', 'review_reason', 'candidates', 'notes'];

    /** National ID and the ID as the file writes it, by position. */
    private const IDENTITY_TEXT = [4, 5];

    private const REVIEW_TEXT = [3];

    public function __construct(
        private readonly StructureCells $structure,
        private readonly LookupMapCache $lookups,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('sheet_check.export.title');
    }

    public function fileStem(): string
    {
        return 'sheet-check';
    }

    public function permissions(): array
    {
        return [Permission::CaseStudiesView->value, Permission::PersonsView->value, Permission::CaseStudiesExport->value];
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
        return $this->headings(self::RECEIVED_KEYS);
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::RECEIVED_KEYS;
    }

    public function columnHeadings(): array
    {
        $keys = array_values(array_unique([...self::RECEIVED_KEYS, ...self::NOT_RECEIVED_KEYS, ...self::REVIEW_KEYS]));

        return array_combine($keys, $this->headings($keys));
    }

    public function filterLabels(): array
    {
        return [];
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return self::IDENTITY_TEXT;
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return [];
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        return $this->receivedRows($this->kept($criteria, SheetCheckStatus::Received));
    }

    public function sheets(ExportCriteria $criteria): array
    {
        $received = $this->receivedRows($this->kept($criteria, SheetCheckStatus::Received));
        $notReceived = $this->notReceivedRows($this->kept($criteria, SheetCheckStatus::NotReceived, SheetCheckStatus::NotFound));
        $review = $this->kept($criteria, SheetCheckStatus::Review);
        $sheets = [
            $this->sheet('received', self::RECEIVED_KEYS, $received, self::IDENTITY_TEXT),
            $this->sheet('not_received', self::NOT_RECEIVED_KEYS, $notReceived, self::IDENTITY_TEXT),
        ];

        if ($review !== []) {
            $sheets[] = $this->sheet('review', self::REVIEW_KEYS, $this->reviewRows($review), self::REVIEW_TEXT);
        }

        return $sheets;
    }

    public function auditDetails(array $counts): array
    {
        return [
            'type' => self::KEY,
            'format' => 'xlsx',
            'received' => $counts['received'] ?? 0,
            'not_received' => $counts['not_received'] ?? 0,
            'review' => $counts['review'] ?? 0,
        ];
    }

    /**
     * @param  list<string>  $keys
     * @param  iterable<list<scalar|null>>  $rows
     * @param  list<int>  $textColumns
     */
    private function sheet(string $key, array $keys, iterable $rows, array $textColumns): ExportSheet
    {
        return new ExportSheet($key, (string) __("sheet_check.export.sheets.$key"), $this->headings($keys), $keys, $rows, $textColumns);
    }

    /** @return list<SheetRowResult> the rows of these statuses in the order of the file, without the repeated ones */
    private function kept(ExportCriteria $criteria, SheetCheckStatus ...$statuses): array
    {
        $rows = $criteria->query instanceof SheetCheckResult ? $criteria->query->rows : [];

        return array_values(array_filter(
            $rows,
            fn (SheetRowResult $row): bool => $row->duplicateOf === null && in_array($row->status, $statuses, true),
        ));
    }

    /**
     * @param  list<SheetRowResult>  $rows
     * @return Generator<int, list<scalar|null>>
     */
    private function receivedRows(array $rows): Generator
    {
        foreach ($this->identityCells($rows) as $index => $identity) {
            yield [...$identity, ...$this->paymentCells($rows[$index]), $this->notes($rows[$index])];
        }
    }

    /**
     * @param  list<SheetRowResult>  $rows
     * @return Generator<int, list<scalar|null>>
     */
    private function notReceivedRows(array $rows): Generator
    {
        foreach ($this->identityCells($rows) as $index => $identity) {
            $reason = $rows[$index]->reason ?? SheetCheckReason::NotRegistered;

            yield [...$identity, $reason->label(), $this->notes($rows[$index])];
        }
    }

    /**
     * @param  list<SheetRowResult>  $rows
     * @return Generator<int, list<scalar|null>>
     */
    private function reviewRows(array $rows): Generator
    {
        foreach ($rows as $result) {
            $first = $result->notes[0]['note'] ?? null;

            yield [
                $result->row->serial, $result->row->row, $result->row->name, $result->row->idText,
                $first?->label(), $this->candidates($result), $this->notes($result),
            ];
        }
    }

    /**
     * The cells both lists of people begin with: the row of the file, the person of the registry and, per FR-EXP-07,
     * the four organisational columns.
     *
     * @param  list<SheetRowResult>  $rows
     * @return list<list<scalar|null>>
     */
    private function identityCells(array $rows): array
    {
        $people = array_map(fn (SheetRowResult $result): ?SheetEntity => SheetCheckPresenter::shown($result->person), $rows);
        $structure = $this->structureCells($people);

        return array_map(fn (SheetRowResult $result, ?SheetEntity $person, array $cells): array => [
            $result->row->serial, $result->row->row, $result->row->name, $person?->name, $person?->nationalId,
            $result->row->idText, ...$cells,
        ], $rows, $people, $structure);
    }

    /**
     * A person known only from humanitarian cases has a governorate and nothing else of the structure.
     *
     * @param  list<SheetEntity|null>  $people
     * @return list<list<string|null>>
     */
    private function structureCells(array $people): array
    {
        $registry = $this->structure->forPeople(array_map(fn (?SheetEntity $person): ?int => $person?->personId, $people));
        $governorates = $this->lookups->governorates();

        return array_map(function (?SheetEntity $person, array $cells) use ($governorates): array {
            if ($person === null || $person->personId !== null) {
                return $cells;
            }

            return StructureCells::governorateOnly($person->governorateId === null ? null : ($governorates[$person->governorateId] ?? null));
        }, $people, $registry);
    }

    /** @return list<int|string> the count, then the days, amounts, numbers and kinds of the payments in one order */
    private function paymentCells(SheetRowResult $result): array
    {
        $receipts = SheetCheckPresenter::shown($result->person)?->receipts ?? [];
        $joined = fn (callable $value): string => implode('، ', array_map($value, $receipts));

        return [
            count($receipts),
            $joined(fn (SheetReceipt $receipt): string => SheetCheckPresenter::day($receipt->date) ?? Money::PLACEHOLDER),
            $joined(fn (SheetReceipt $receipt): string => Money::format($receipt->amount, Currency::tryFrom((string) $receipt->currency))),
            $joined(fn (SheetReceipt $receipt): string => $receipt->number),
            $joined(fn (SheetReceipt $receipt): string => (string) __("sheet_check.types.{$receipt->type}")),
        ];
    }

    private function notes(SheetRowResult $result): string
    {
        return implode('، ', array_map(
            fn (array $note): string => $note['detail'] === null ? $note['note']->label() : $note['note']->label().': '.$note['detail'],
            $result->notes,
        ));
    }

    /** The people a row could mean; none where a record the user may not see is the reason. */
    private function candidates(SheetRowResult $result): string
    {
        if ($result->has(SheetCheckNote::HiddenRecord)) {
            return '';
        }

        $offered = array_filter(array_column($result->candidates, 'entity'), fn (SheetEntity $person): bool => $person->offerable);

        return implode(' | ', array_map($this->candidate(...), $offered));
    }

    private function candidate(SheetEntity $person): string
    {
        // Somebody paid only by a record the user may not see is neither «استلم» nor «لم يستلم».
        $state = match (true) {
            $person->received() => SheetCheckStatus::Received->label(),
            $person->hiddenReceipt => null,
            default => SheetCheckStatus::NotReceived->label(),
        };

        return implode(' - ', array_filter([$person->name, $person->nationalId, $state], filled(...)));
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function headings(array $keys): array
    {
        return array_map(fn (string $key): string => (string) __("sheet_check.export.columns.$key"), $keys);
    }
}
