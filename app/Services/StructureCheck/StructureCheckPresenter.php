<?php

namespace App\Services\StructureCheck;

use App\Enums\Contracts\HasArabicLabel;
use App\Enums\StructureCheckFieldState;
use App\Services\Lookups\LookupMapCache;
use App\Services\SavedLists\SavedListPresenter;
use BackedEnum;

/**
 * The JSON answer of one check.
 *
 * @phpstan-import-type StructureCard from StructureCheckRowVerdict
 */
final class StructureCheckPresenter
{
    public function __construct(
        private readonly SavedListPresenter $lists,
        private readonly LookupMapCache $lookups,
    ) {}

    /** @return array<string, mixed> */
    public function present(StructureCheckResult $result): array
    {
        $file = $result->file;
        $governorates = $this->lookups->governorates();

        return [
            'file_sha256' => $result->fileHash,
            'sheets' => $file->sheets,
            'sheet' => $file->sheet,
            'other_sheets' => $file->otherSheets,
            'columns' => [
                'header_row' => $file->columns->headerRow,
                'chosen' => $file->columns->chosen(),
                'list' => $file->columns->list,
            ],
            'needs_columns' => $result->needsColumns(),
            'summary' => $result->summary(),
            'field_differences' => $this->fieldDifferences($result),
            'ignored' => $file->ignored,
            'rows' => array_map(fn (StructureCheckRowVerdict $row): array => $this->row($row, $result->cards, $governorates), $result->rows),
        ];
    }

    public static function fieldLabel(string $field): string
    {
        return (string) __("saved_lists.fields.{$field}");
    }

    /** @return list<array{field: string, label: string, count: int}> in the order of the columns */
    private function fieldDifferences(StructureCheckResult $result): array
    {
        $counts = $result->fieldDifferences();
        $fields = array_values(array_filter(StructureCheckFieldReader::FIELDS, fn (string $field): bool => isset($counts[$field])));

        return array_map(fn (string $field): array => ['field' => $field, 'label' => self::fieldLabel($field), 'count' => $counts[$field]], $fields);
    }

    /**
     * @param  array<int, StructureCard>  $cards
     * @param  array<int, string>  $governorates
     * @return array<string, mixed>
     */
    private function row(StructureCheckRowVerdict $row, array $cards, array $governorates): array
    {
        $said = fn (BackedEnum&HasArabicLabel $value): array => ['value' => $value->value, 'label' => $value->label()];
        $look = $row->look === null ? null : $this->lists->candidates($row->look, $cards, $governorates);

        return [
            'row' => $row->row->row,
            'name' => $row->row->name,
            'national_id' => $row->row->idText,
            'status' => $said($row->status),
            'id_check' => $said($row->idState),
            'name_check' => $said($row->nameState),
            'reason' => $row->look === null ? null : $row->reason?->label(),
            'person' => $row->personId === null ? null : ['id' => $row->personId, 'name' => $row->registryName, 'national_id' => $row->registryId],
            'registry_name' => $row->registryName,
            'fields' => $this->fields($row),
            'differing' => array_map(fn (StructureCheckFieldVerdict $field): string => $field->field, $row->differences()),
            'candidates' => $look['candidates'] ?? [],
            'outside' => $look['outside'] ?? [],
            'more' => $look['more'] ?? 0,
            'repeated' => $row->repeatedRows,
            'repeated_count' => $row->repeatedCount,
        ];
    }

    /** @return list<array<string, string|null>> the values the file says, without the name, which has its own check */
    private function fields(StructureCheckRowVerdict $row): array
    {
        $said = array_filter($row->fields, fn (StructureCheckFieldVerdict $field): bool => $field->field !== 'name' && $field->state !== StructureCheckFieldState::NotInSheet);

        return array_values(array_map(fn (StructureCheckFieldVerdict $field): array => [
            'field' => $field->field,
            'label' => self::fieldLabel($field->field),
            'state' => $field->state->value,
            'state_label' => $field->state->label(),
            'file' => $field->file,
            'registry' => $field->registry,
        ], $said));
    }
}
