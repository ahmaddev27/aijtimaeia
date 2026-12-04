<?php

namespace App\Services\Export\Definitions;

use App\Enums\DataCopyFormat;
use App\Enums\LookupType;
use App\Enums\Permission;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\User;
use App\Repositories\Contracts\DataCopyRepository;
use App\Services\Export\DedicatedRouteExport;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportSheet;
use App\Services\Export\WorkbookDefinition;
use App\Services\Lookups\LookupMapCache;
use Generator;
use Illuminate\Database\Eloquent\Model;

/**
 * The registry and its structure in one workbook (FR-EXP-08): the people (not deleted), their organisational roles and
 * the five lookup tables, as seven sheets. Names come from the cached lookup maps; people and roles are read in keyset
 * batches by `id`, so memory stays flat at 100K rows.
 */
final class DataCopyExport extends ExcelOnlyDefinition implements DedicatedRouteExport, WorkbookDefinition
{
    public const KEY = 'data_copy';

    public const BATCH_SIZE = 1000;

    private const PERSON_KEYS = [
        'national_id', 'id_status', 'full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary',
        'phone_secondary', 'governorate', 'sector', 'region', 'org_task', 'is_verified', 'is_leadership',
        'in_allowance_list', 'source', 'created_at', 'updated_at',
    ];

    /** National ID and both phones, by position in PERSON_KEYS. */
    private const PERSON_TEXT = [0, 7, 8];

    private const ROLE_KEYS = ['national_id', 'full_name', 'title', 'committee', 'source'];

    public function __construct(
        private readonly DataCopyRepository $copy,
        private readonly LookupMapCache $lookups,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return (string) __('data_copy.title');
    }

    public function fileStem(): string
    {
        return 'data-copy';
    }

    public function permissions(): array
    {
        return [Permission::DataExportFull->value];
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
        return $this->headings(self::PERSON_KEYS);
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return self::PERSON_KEYS;
    }

    public function columnHeadings(): array
    {
        return array_combine(self::PERSON_KEYS, $this->headings(self::PERSON_KEYS));
    }

    public function filterLabels(): array
    {
        return [];
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return self::PERSON_TEXT;
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return [];
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        return $this->personRows();
    }

    public function sheets(ExportCriteria $criteria): array
    {
        return [
            new ExportSheet('persons', $this->sheetName('persons'), $this->columns($criteria), self::PERSON_KEYS, $this->personRows(), self::PERSON_TEXT),
            new ExportSheet('person_roles', $this->sheetName('person_roles'), $this->headings(self::ROLE_KEYS), self::ROLE_KEYS, $this->roleRows(), [0]),
            $this->lookupSheet('governorates', LookupType::Governorate, ['name', 'is_active']),
            $this->lookupSheet('sectors', LookupType::Sector, ['name', 'governorate', 'is_active']),
            $this->lookupSheet('regions', LookupType::Region, ['name', 'sector', 'governorate', 'is_active']),
            $this->lookupSheet('org_tasks', LookupType::OrgTask, ['name', 'is_active']),
            $this->lookupSheet('committees', LookupType::Committee, ['name', 'is_active']),
        ];
    }

    public function auditDetails(array $counts): array
    {
        return [
            'type' => self::KEY,
            'format' => DataCopyFormat::Xlsx->value,
            'persons' => $counts['persons'] ?? 0,
            'person_roles' => $counts['person_roles'] ?? 0,
        ];
    }

    /** @return Generator<int, list<scalar|null>> */
    private function personRows(): Generator
    {
        $maps = $this->maps();
        $afterId = 0;

        do {
            $batch = $this->copy->personBatch($afterId, self::BATCH_SIZE);

            foreach ($batch as $person) {
                yield $this->personRow($person, $maps);
                $afterId = $person->id;
            }
        } while (count($batch) === self::BATCH_SIZE);
    }

    /**
     * @param  array<string, array<int, mixed>>  $maps
     * @return list<scalar|null>
     */
    private function personRow(Person $person, array $maps): array
    {
        return [
            $person->national_id, $person->id_status->label(), $person->full_name, $person->gender?->label(),
            $person->birth_date?->format('d-m-Y'), $person->marital_status?->label($person->gender), $person->address,
            $person->phone_primary, $person->phone_secondary,
            $maps['governorate'][$person->governorate_id] ?? null,
            $maps['sector'][$person->sector_id][0] ?? null,
            $maps['region'][$person->region_id][0] ?? null,
            $maps['org_task'][$person->org_task_id] ?? null,
            $this->yesNo($person->is_verified), $this->yesNo($person->is_leadership), $this->yesNo($person->in_allowance_list),
            $person->source->label(),
            $person->created_at?->format('d-m-Y H:i'), $person->updated_at?->format('d-m-Y H:i'),
        ];
    }

    /** @return Generator<int, list<scalar|null>> */
    private function roleRows(): Generator
    {
        $committees = $this->lookups->committees();
        $afterId = 0;

        do {
            $batch = $this->copy->roleBatch($afterId, self::BATCH_SIZE);

            foreach ($batch as $role) {
                yield $this->roleRow($role, $committees);
                $afterId = $role->id;
            }
        } while (count($batch) === self::BATCH_SIZE);
    }

    /**
     * @param  array<int, string>  $committees
     * @return list<scalar|null>
     */
    private function roleRow(PersonRole $role, array $committees): array
    {
        return [
            $role->getAttribute('person_national_id'), $role->getAttribute('person_name'), $role->title,
            $committees[$role->committee_id] ?? null, $role->source->label(),
        ];
    }

    /** @param  list<string>  $keys */
    private function lookupSheet(string $sheetKey, LookupType $type, array $keys): ExportSheet
    {
        return new ExportSheet($sheetKey, $this->sheetName($sheetKey), $this->headings($keys), $keys, $this->lookupRows($type), []);
    }

    /** @return Generator<int, list<scalar|null>> */
    private function lookupRows(LookupType $type): Generator
    {
        $maps = $this->maps();

        foreach ($this->copy->lookupRows($type) as $row) {
            yield $this->lookupRow($type, $row, $maps);
        }
    }

    /**
     * @param  array<string, array<int, mixed>>  $maps
     * @return list<scalar|null>
     */
    private function lookupRow(LookupType $type, Model $row, array $maps): array
    {
        $active = (string) __($row->getAttribute('is_active') ? 'data_copy.active' : 'data_copy.inactive');

        return match ($type) {
            LookupType::Sector => [$row->getAttribute('name'), $maps['governorate'][$row->getAttribute('governorate_id')] ?? null, $active],
            LookupType::Region => $this->regionRow($row, $maps, $active),
            default => [$row->getAttribute('name'), $active],
        };
    }

    /**
     * @param  array<string, array<int, mixed>>  $maps
     * @return list<scalar|null>
     */
    private function regionRow(Model $row, array $maps, string $active): array
    {
        $sector = $maps['sector'][$row->getAttribute('sector_id')] ?? null;

        return [$row->getAttribute('name'), $sector[0] ?? null, $maps['governorate'][$sector[1] ?? 0] ?? null, $active];
    }

    /** @return array<string, array<int, mixed>> read once: a cache read per cell would cost minutes */
    private function maps(): array
    {
        return [
            'governorate' => $this->lookups->governorates(),
            'sector' => $this->lookups->sectors(),
            'region' => $this->lookups->regions(),
            'org_task' => $this->lookups->orgTasks(),
        ];
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function headings(array $keys): array
    {
        return array_map(fn (string $key): string => (string) __("data_copy.columns.$key"), $keys);
    }

    private function sheetName(string $key): string
    {
        return (string) __("data_copy.sheets.$key");
    }

    private function yesNo(bool $value): string
    {
        return (string) __($value ? 'export.yes' : 'export.no');
    }
}
