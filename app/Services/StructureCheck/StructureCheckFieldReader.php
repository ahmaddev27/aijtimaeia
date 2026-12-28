<?php

namespace App\Services\StructureCheck;

use App\Enums\StructureCheckFieldState;
use App\Models\Person;
use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Services\Lookups\LookupMapCache;
use App\Services\SavedLists\SavedListDiffVerdict;
use App\Services\SheetCheck\SheetCellParser;
use App\Services\SheetCheck\SheetRow;
use App\Support\PhoneNormalizer;
use Closure;

/**
 * Lays the values of a row beside those of its person. Whether two values differ is decided by SavedListDiffReader
 * alone, so this check and the saved lists never disagree; here only the values themselves are read.
 */
final class StructureCheckFieldReader
{
    public const FIELDS = [
        'name', 'national_id', 'governorate', 'sector', 'region', 'org_task', 'phone_primary', 'phone_secondary', 'gender',
    ];

    public function __construct(
        private readonly LookupMapCache $lookups,
        private readonly SheetCellParser $cells,
    ) {}

    /**
     * The lookup maps are read once, here, not for every row.
     *
     * @return Closure(SheetRow, Person|null, list<SavedListDiffVerdict>): list<StructureCheckFieldVerdict> one verdict per entry of FIELDS
     */
    public function reader(): Closure
    {
        $maps = [
            'governorates' => $this->lookups->governorates(),
            'sectors' => $this->lookups->sectors(),
            'regions' => $this->lookups->regions(),
            'tasks' => $this->lookups->orgTasks(),
        ];

        return fn (SheetRow $row, ?Person $person, array $differences): array => $this->read($row, $person, $differences, $maps);
    }

    /**
     * @param  list<SavedListDiffVerdict>  $differences
     * @param  array{governorates: array<int, string>, sectors: array<int, array{0: string, 1: int}>, regions: array<int, array{0: string, 1: int}>, tasks: array<int, string>}  $maps
     * @return list<StructureCheckFieldVerdict>
     */
    private function read(SheetRow $row, ?Person $person, array $differences, array $maps): array
    {
        $file = $this->fileValues($row);
        $held = $person === null ? [] : $this->registryValues($person, $file, $maps);
        $found = array_column($differences, null, 'field');

        return array_map(function (string $field) use ($row, $person, $file, $held, $found): StructureCheckFieldVerdict {
            $difference = $found[$field] ?? null;
            $written = $difference === null ? $file[$field] : $difference->file;
            $registry = $difference === null ? ($held[$field] ?? null) : $difference->structure;

            return new StructureCheckFieldVerdict($field, $this->state($row, $person, $field, $file[$field], $difference), $written, $registry);
        }, self::FIELDS);
    }

    private function state(SheetRow $row, ?Person $person, string $field, ?string $value, ?SavedListDiffVerdict $difference): StructureCheckFieldState
    {
        return match (true) {
            $difference !== null => $difference->structure === null ? StructureCheckFieldState::RegistryEmpty : StructureCheckFieldState::Differs,
            $this->unread($row, $field) => StructureCheckFieldState::Unread,
            $value === null => StructureCheckFieldState::NotInSheet,
            $person === null => StructureCheckFieldState::NotCompared,
            default => StructureCheckFieldState::Match,
        };
    }

    /** A cell that holds something from which no value can be taken was never compared. */
    private function unread(SheetRow $row, string $field): bool
    {
        return match ($field) {
            'national_id' => $row->idText !== null && $this->cells->digitCount($row->idText) === 0,
            'phone_primary' => $row->phoneText !== null && PhoneNormalizer::extract($row->phoneText) === [],
            'phone_secondary' => $row->phoneSecondaryText !== null && PhoneNormalizer::extract($row->phoneSecondaryText) === []
                && count(PhoneNormalizer::extract($row->phoneText)) < 2,
            'gender' => $row->genderText !== null && CaseImportConverter::gender($row->genderText)->value === null,
            default => false,
        };
    }

    /** @return array<string, string|null> */
    private function fileValues(SheetRow $row): array
    {
        $phones = PhoneNormalizer::extract($row->phoneText);
        $second = PhoneNormalizer::extract($row->phoneSecondaryText)[0] ?? $phones[1] ?? null;

        return [
            'name' => $row->name,
            'national_id' => $row->idText,
            'governorate' => $row->governorateText,
            'sector' => $row->sectorText,
            'region' => $row->regionText,
            'org_task' => $row->taskText,
            'phone_primary' => $phones[0] ?? $row->phoneText,
            'phone_secondary' => $second !== null && $second === ($phones[0] ?? null) ? null : ($second ?? $row->phoneSecondaryText),
            'gender' => $row->genderText,
        ];
    }

    /**
     * @param  array<string, string|null>  $file
     * @param  array{governorates: array<int, string>, sectors: array<int, array{0: string, 1: int}>, regions: array<int, array{0: string, 1: int}>, tasks: array<int, string>}  $maps
     * @return array<string, string|null>
     */
    private function registryValues(Person $person, array $file, array $maps): array
    {
        $unit = fn (?int $id, array $map): ?string => $id === null ? null : ($map[$id][0] ?? null);

        return [
            'name' => $person->full_name,
            'national_id' => $person->national_id ?? $person->national_id_raw,
            'governorate' => $person->governorate_id === null ? null : ($maps['governorates'][$person->governorate_id] ?? null),
            'sector' => $unit($person->sector_id, $maps['sectors']),
            'region' => $unit($person->region_id, $maps['regions']),
            'org_task' => $person->org_task_id === null ? null : ($maps['tasks'][$person->org_task_id] ?? null),
            'phone_primary' => $this->heldPhone($file['phone_primary'], $person, $person->phone_primary),
            'phone_secondary' => $this->heldPhone($file['phone_secondary'], $person, $person->phone_secondary),
            'gender' => $person->gender?->label(),
        ];
    }

    /** A phone of the file that the person has in the other place matches, so that one is shown. */
    private function heldPhone(?string $written, Person $person, ?string $own): ?string
    {
        foreach ([$person->phone_primary, $person->phone_secondary] as $stored) {
            if ($stored !== null && $written !== null && (PhoneNormalizer::normalize($stored) ?? $stored) === $written) {
                return $stored;
            }
        }

        return $own;
    }
}
