<?php

namespace App\Services\SheetCheck;

use App\Enums\Currency;
use App\Enums\SheetCheckNote;
use App\Enums\SheetNameRelation;
use App\Services\Lookups\LookupMapCache;
use Carbon\CarbonImmutable;

/** A finished check as the page reads it. Of a person who may not be offered nothing leaves the server. */
class SheetCheckPresenter
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /** The person as far as they may be shown: null for one known only from records the user may not see. */
    public static function shown(?SheetEntity $person): ?SheetEntity
    {
        return $person?->offerable === true ? $person : null;
    }

    /** A Y-m-d day as the screens and the workbook write it, dd-mm-yyyy. */
    public static function day(?string $date): ?string
    {
        return $date === null ? null : CarbonImmutable::parse($date)->format('d-m-Y');
    }

    /** @return array<string, mixed> */
    public function present(SheetCheckResult $result): array
    {
        $governorates = $this->lookups->governorates();
        $file = $result->file;

        return [
            'file_sha256' => $result->fileHash,
            'sheets' => $file->sheets,
            'sheet' => $file->sheet,
            'other_sheets' => $file->otherSheets,
            'columns' => [
                'header_row' => $file->columns->headerRow,
                'list' => $file->columns->list,
                'chosen' => $file->columns->chosen(),
            ],
            'needs_columns' => $result->needsColumns(),
            'summary' => $result->summary(),
            'ignored' => $file->ignored,
            'rows' => array_map(fn (SheetRowResult $row): array => $this->row($row, $governorates), $result->rows),
        ];
    }

    /**
     * @param  array<int, string>  $governorates
     * @return array<string, mixed>
     */
    private function row(SheetRowResult $result, array $governorates): array
    {
        $person = self::shown($result->person);

        return [
            ...$this->fileCells($result->row),
            'status' => $result->status->value,
            'status_label' => $result->status->label(),
            'reason' => $result->reason?->value,
            'reason_label' => $result->reason?->label(),
            'person' => $person === null ? null : $this->person($person, $governorates),
            'matched_by' => $result->matchedBy,
            'notes' => array_map($this->note(...), $result->notes),
            'receipts' => array_map($this->receipt(...), $person === null ? [] : $person->receipts),
            'candidates' => $this->candidates($result->candidates, $governorates),
            'more_candidates' => $result->moreCandidates,
            'choice' => $result->choice,
            'choice_token' => $result->choiceToken,
            'duplicate_of' => $result->duplicateOf,
            'duplicate_rows' => $result->duplicateRows,
        ];
    }

    /** @return array<string, int|string|null> */
    private function fileCells(SheetRow $row): array
    {
        return [
            'row' => $row->row,
            'serial' => $row->serial,
            'file_name' => $row->name,
            'file_id' => $row->idText,
            'file_amount' => $row->amount,
            'file_currency' => $row->currency,
            'file_date' => self::day($row->date),
        ];
    }

    /**
     * @param  array<int, string>  $governorates
     * @return array<string, int|string|null>
     */
    private function person(SheetEntity $person, array $governorates): array
    {
        return [
            'ref' => $person->ref,
            'source' => $person->personId === null ? 'external' : 'registry',
            'id' => $person->personId,
            'name' => $person->name,
            'national_id' => $person->nationalId,
            'governorate' => $this->governorate($person, $governorates),
        ];
    }

    /**
     * @param  array{note: SheetCheckNote, detail: string|null}  $note
     * @return array{key: string, label: string, detail: string|null}
     */
    private function note(array $note): array
    {
        return ['key' => $note['note']->value, 'label' => $note['note']->label(), 'detail' => $note['detail']];
    }

    /** @return array<string, int|string|null> */
    private function receipt(SheetReceipt $receipt): array
    {
        return [
            'type' => $receipt->type,
            'type_label' => (string) __("sheet_check.types.{$receipt->type}"),
            'id' => $receipt->id,
            'number' => $receipt->number,
            'date' => self::day($receipt->date),
            'amount' => $receipt->amount,
            'currency' => Currency::tryFrom((string) $receipt->currency)?->value,
        ];
    }

    /**
     * @param  list<array{entity: SheetEntity, relation: SheetNameRelation}>  $candidates
     * @param  array<int, string>  $governorates
     * @return list<array<string, bool|int|string|null>>
     */
    private function candidates(array $candidates, array $governorates): array
    {
        $offered = array_filter($candidates, fn (array $candidate): bool => $candidate['entity']->offerable);

        return array_values(array_map(
            fn (array $candidate): array => $this->candidate($candidate['entity'], $candidate['relation'], $governorates),
            $offered,
        ));
    }

    /**
     * @param  array<int, string>  $governorates
     * @return array<string, bool|int|string|null>
     */
    private function candidate(SheetEntity $person, SheetNameRelation $relation, array $governorates): array
    {
        $last = $person->receipts === [] ? null : $person->receipts[array_key_last($person->receipts)];

        return [
            'ref' => $person->ref,
            'name' => $person->name,
            'national_id' => $person->nationalId,
            'governorate' => $this->governorate($person, $governorates),
            'relation' => $relation->value,
            'relation_label' => $relation->label(),
            // Null: paid only by a record this user may not see, so neither «استلم» nor «لم يستلم».
            'received' => $person->received() ?: ($person->hiddenReceipt ? null : false),
            'count' => count($person->receipts),
            'last_date' => self::day($last?->date),
        ];
    }

    /** @param  array<int, string>  $governorates */
    private function governorate(SheetEntity $person, array $governorates): ?string
    {
        return $person->governorateId === null ? null : ($governorates[$person->governorateId] ?? null);
    }
}
