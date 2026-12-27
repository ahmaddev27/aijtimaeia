<?php

namespace App\Services\Export\Definitions;

use App\Enums\AuditSubjectType;
use App\Enums\Permission;
use App\Enums\SavedListWaitReason;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Export\DedicatedRouteExport;
use App\Services\Export\ExcelOnlyDefinition;
use App\Services\Export\ExportCriteria;
use App\Services\Export\HasSheetName;
use App\Services\Export\StructureCells;
use App\Services\SavedLists\SavedListAidReader;
use App\Services\SheetCheck\SheetCheckPresenter;
use Illuminate\Database\Eloquent\Collection;
use WeakMap;

/**
 * One saved list as a workbook: every row in the order it was saved, whatever the screen filtered, with what the file
 * wrote beside what the registry holds. The aid columns are there only for a user who may see case studies.
 */
class SavedListExport extends ExcelOnlyDefinition implements DedicatedRouteExport, HasSheetName
{
    public const KEY = 'saved_list';

    private const KEYS = [
        'serial', 'file_name', 'file_id', 'phone', 'phone_secondary', 'event_date', 'task', 'governorate', 'file_sector',
        'file_region', 'gender', 'status', 'method', 'differences',
        'registry_name', 'registry_id', 'structure_governorate', 'sector', 'region', 'structure_task',
    ];

    private const AID_KEYS = ['aid_count', 'aid_last', 'note'];

    /** The ID as the file writes it, the two phones and the registry's ID, by position in KEYS. */
    private const TEXT_COLUMNS = [2, 3, 4, 15];

    private const FILTER_LABEL = 'رقم الكشف';

    /** What Excel refuses in the name of a worksheet, and the most characters it takes. */
    private const SHEET_NAME_FORBIDDEN = [':', '\\', '/', '?', '*', '[', ']'];

    private const SHEET_NAME_LENGTH = 31;

    private const SHEET_NAME_RESERVED = 'History';

    /** @var WeakMap<ExportCriteria, SavedList> the list of one export is read once for its headings and its name */
    private WeakMap $found;

    public function __construct(
        private readonly SavedListRepository $lists,
        private readonly StructureCells $structure,
        private readonly SavedListAidReader $aid,
    ) {
        $this->found = new WeakMap;
    }

    public static function forList(int $listId): ExportCriteria
    {
        return new ExportCriteria(['saved_list_id' => $listId], $listId);
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function title(): string
    {
        return AuditSubjectType::SavedList->label();
    }

    public function fileStem(): string
    {
        return 'saved-list';
    }

    public function permissions(): array
    {
        return [Permission::PersonsView->value, Permission::SavedListsView->value, Permission::PersonsExport->value];
    }

    public function rules(): array
    {
        return [];
    }

    public function criteria(array $input, User $user): ExportCriteria
    {
        return self::forList((int) ($input['saved_list_id'] ?? 0));
    }

    public function columns(ExportCriteria $criteria): array
    {
        return array_values($this->headings($this->columnKeys($criteria)));
    }

    public function sheetName(ExportCriteria $criteria): string
    {
        $name = str_replace(self::SHEET_NAME_FORBIDDEN, '', $this->listOf($criteria)->name);
        // Trimmed after the cut, which can leave a space or an apostrophe at the end.
        $name = trim(mb_substr(trim($name, " '"), 0, self::SHEET_NAME_LENGTH), " '");
        $refused = $name === '' || strcasecmp($name, self::SHEET_NAME_RESERVED) === 0;

        return $refused ? (string) __('saved_lists.export.sheet') : $name;
    }

    private function listOf(ExportCriteria $criteria): SavedList
    {
        return $this->found[$criteria] ??= $this->lists->find((int) $criteria->query);
    }

    public function columnKeys(ExportCriteria $criteria): array
    {
        return $this->viewer()?->can(Permission::CaseStudiesView->value) ? [...self::KEYS, ...self::AID_KEYS] : self::KEYS;
    }

    public function columnHeadings(): array
    {
        return $this->headings([...self::KEYS, ...self::AID_KEYS]);
    }

    public function filterLabels(): array
    {
        return ['saved_list_id' => self::FILTER_LABEL];
    }

    public function textColumns(ExportCriteria $criteria): array
    {
        return self::TEXT_COLUMNS;
    }

    public function auditFilters(ExportCriteria $criteria): array
    {
        return ['saved_list_id' => $criteria->query];
    }

    public function rows(ExportCriteria $criteria): iterable
    {
        $viewer = $this->viewer();
        $withAid = (bool) $viewer?->can(Permission::CaseStudiesView->value);
        $serial = 0;

        foreach ($this->lists->rowsInChunks((int) $criteria->query) as $chunk) {
            $structure = $this->structure->forPeople($chunk->map(fn (SavedListRow $row): ?int => $row->person_id)->values()->all());
            $aid = $withAid ? $this->aidOf($chunk, $viewer) : null;

            foreach ($chunk->values() as $index => $row) {
                $cells = [++$serial, ...$this->fileCells($row), ...$this->registryCells($row), ...$structure[$index]];

                yield $aid === null ? $cells : [...$cells, ...$this->aidCells($row->person_id === null ? null : ($aid[$row->person_id] ?? null), $row)];
            }
        }
    }

    /** The one asking: the manager hands a definition no user, and the columns depend on what this one may see. */
    private function viewer(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function headings(array $keys): array
    {
        $headings = [];

        foreach ($keys as $key) {
            $headings[$key] = (string) __("saved_lists.export.columns.$key");
        }

        return $headings;
    }

    /** @return list<string|null> the columns the file itself gave */
    private function fileCells(SavedListRow $row): array
    {
        return [
            $row->name, $row->national_id_text, $row->phone_text, $row->phone_secondary_text,
            $row->event_date?->format('d-m-Y') ?? $row->event_date_text,
            $row->task_text, $row->governorate_text, $row->sector_text, $row->region_text, $row->gender_text,
        ];
    }

    /** @return list<string|null> the state of the row, why, what differs and the person it is tied to */
    private function registryCells(SavedListRow $row): array
    {
        $person = $row->person;
        $differences = array_map(fn (string $field): string => (string) __("saved_lists.fields.$field"), $row->diff_fields ?? []);

        return [
            $this->state($row),
            $row->link_source?->label() ?? $row->wait_reason?->label(),
            $differences === [] ? null : implode('، ', $differences),
            $person?->full_name,
            $person->national_id ?? $person?->national_id_raw,
        ];
    }

    private function state(SavedListRow $row): string
    {
        $state = match (true) {
            $row->person === null => $row->wait_reason === SavedListWaitReason::NotInStructure ? 'missing' : 'waiting',
            $row->person->trashed() => 'deleted',
            ($row->diff_fields ?? []) !== [] => 'differs',
            default => 'linked',
        };

        return (string) __("saved_lists.export.states.$state");
    }

    /**
     * @param  Collection<int, SavedListRow>  $chunk
     * @return array<int, array{count: int, last_date: string|null, hidden: bool}>
     */
    private function aidOf(Collection $chunk, User $viewer): array
    {
        $ids = $chunk->map(fn (SavedListRow $row): ?int => $row->person_id)->filter()->unique()->values()->all();

        return $this->aid->summaries($ids, $viewer);
    }

    /**
     * @param  array{count: int, last_date: string|null, hidden: bool}|null  $summary
     * @return list<int|string|null> empty cells for a row without a person, so «0» is only said of somebody
     */
    private function aidCells(?array $summary, SavedListRow $row): array
    {
        if ($row->person_id === null) {
            return [null, null, null];
        }

        return [
            $summary['count'] ?? 0,
            SheetCheckPresenter::day($summary['last_date'] ?? null),
            ($summary['hidden'] ?? false) ? (string) __('saved_lists.export.hidden') : null,
        ];
    }
}
