<?php

namespace App\Services\Import\Diff;

use App\Enums\Gender;
use App\Enums\ImportChoice;
use App\Enums\ImportDiffKind;
use App\Enums\MaritalStatus;
use App\Models\Person;
use App\Services\Import\CaseStudies\CaseImportColumns;
use App\Services\Import\CaseStudies\CaseImportRow;
use App\Services\Lookups\LookupMapCache;

/**
 * Describes how a row of an import file differs from the registry (#264), for the committee import and the governorate
 * import alike. Values are shown as the user reads them: labels and lookup names, never raw codes or ids.
 */
class ImportDiffDescriber
{
    private const COLUMN_OF_FIELD = ['governorate_id' => 'governorate', 'sector_id' => 'sector', 'region_id' => 'region'];

    public function __construct(private readonly LookupMapCache $lookups) {}

    /**
     * @param  bool  $canAdd  the import may add the person as a new one (the committee, with the permission); else the row can only be skipped
     */
    public function missing(CaseImportRow $row, bool $canAdd): ImportDiffRow
    {
        $allowed = $canAdd ? [ImportChoice::File, ImportChoice::Skip] : [ImportChoice::Skip];

        return new ImportDiffRow($row->number, ImportDiffKind::Missing, $allowed, []);
    }

    /**
     * @param  list<string>  $differing  the person fields that have a value in the registry and a different one in the file
     * @param  bool  $canUseFile  false when writing the file's values would break a rule (the place hierarchy) or the user may not update people
     * @param  bool  $studyGovernorateOnly  the file's governorate goes to the study only, the person keeps their place
     */
    public function differing(CaseImportRow $row, Person $person, array $differing, bool $canUseFile, bool $studyGovernorateOnly = false): ImportDiffRow
    {
        $kind = in_array('full_name', $differing, true) ? ImportDiffKind::Name : ImportDiffKind::Other;
        $allowed = $canUseFile ? [ImportChoice::Ours, ImportChoice::File, ImportChoice::Skip] : [ImportChoice::Ours, ImportChoice::Skip];
        $fields = array_map(fn (string $field): array => [
            'field' => $field,
            'label' => CaseImportColumns::HEADERS[self::COLUMN_OF_FIELD[$field] ?? $field] ?? $field,
            'ours' => $this->display($field, $person->getAttributes()[$field] ?? null),
            'file' => $this->display($field, $row->person[$field] ?? null),
        ], $differing);

        return new ImportDiffRow($row->number, $kind, $allowed, $fields, $studyGovernorateOnly);
    }

    private function display(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'gender' => Gender::tryFrom((string) $value)?->label() ?? (string) $value,
            'marital_status' => MaritalStatus::tryFrom((string) $value)?->label() ?? (string) $value,
            'governorate_id' => $this->lookups->governorates()[(int) $value] ?? null,
            'sector_id' => $this->lookups->sectors()[(int) $value][0] ?? null,
            'region_id' => $this->lookups->regions()[(int) $value][0] ?? null,
            'birth_date' => substr((string) $value, 0, 10),
            default => (string) $value,
        };
    }
}
