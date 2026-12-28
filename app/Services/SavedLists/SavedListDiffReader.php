<?php

namespace App\Services\SavedLists;

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\SavedListLinkSource;
use App\Models\Person;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Services\Lookups\LookupMapCache;
use App\Services\SheetCheck\SheetCellParser;
use App\Services\SheetCheck\SheetRow;
use App\Support\ArabicNormalizer;
use App\Support\NationalId;
use App\Support\PhoneNormalizer;
use Closure;

/**
 * Compares the linked rows of a list with their people as they are now. An empty cell of the file is never a
 * difference, a value the structure lacks is one. Everything is read for all rows at once.
 */
final class SavedListDiffReader
{
    public function __construct(
        private readonly SavedListRepository $lists,
        private readonly SavedListPersonWriter $writer,
        private readonly CaseImportLookups $lookups,
        private readonly LookupMapCache $names,
        private readonly SheetCellParser $cells,
    ) {}

    /**
     * A name is compared only where something else than the name tied the row.
     *
     * @param  array<int, array{row: SheetRow, person: int, source: SavedListLinkSource|null}>  $linked
     * @param  array<int, Person>|null  $people  the living people of the links, when the caller has loaded them
     * @return array<int, list<SavedListDiffVerdict>> under the same keys; none for a deleted person
     */
    public function read(array $linked, ?array $people = null): array
    {
        if ($linked === []) {
            return [];
        }

        $people ??= $this->lists->livePeople(array_values(array_unique(array_column($linked, 'person'))));
        $rows = array_column($linked, 'row');
        $holders = $this->lists->nationalIdHolders($this->ids($rows));
        $tasks = $this->writer->orgTaskIds(array_map(fn (SheetRow $row): ?string => $row->taskText, $rows));

        $compare = $this->comparer($tasks, $holders);

        return array_map(function (array $link) use ($people, $compare): array {
            $person = $people[$link['person']] ?? null;

            return $person === null ? [] : $compare($link['row'], $person, $link['source']);
        }, $linked);
    }

    /**
     * Compares rows with people already at hand. The lookup maps are read once, here.
     *
     * @param  array<string, int>  $tasks  task text => id
     * @param  array<array-key, int>  $holders  national id => person id
     * @return Closure(SheetRow, Person, SavedListLinkSource|null): list<SavedListDiffVerdict>
     */
    public function comparer(array $tasks, array $holders = []): Closure
    {
        $maps = [
            'governorates' => $this->names->governorates(),
            'sectors' => $this->names->sectors(),
            'regions' => $this->names->regions(),
            'tasks' => $this->names->orgTasks(),
        ];
        // A name is compared where the ID or the user tied the row, and for the person that was added from it.
        $named = [SavedListLinkSource::Id, SavedListLinkSource::User, SavedListLinkSource::Added];

        return fn (SheetRow $row, Person $person, ?SavedListLinkSource $source): array => array_values(array_filter([
            in_array($source, $named, true) ? $this->name($row, $person) : null,
            $this->nationalId($row, $person, $holders),
            ...$this->phones($row, $person),
            ...$this->units($row, $person, $maps),
            $this->task($row, $person, $tasks, $maps['tasks']),
            $this->gender($row, $person),
        ]));
    }

    /** @return list<SavedListDiffVerdict> the differences of one linked row */
    public function ofRow(SheetRow $row, int $personId, ?SavedListLinkSource $source): array
    {
        return $this->read([['row' => $row, 'person' => $personId, 'source' => $source]])[0];
    }

    /**
     * @param  list<SheetRow>  $rows
     * @return list<string> the sound IDs of the rows
     */
    private function ids(array $rows): array
    {
        $ids = array_map(fn (SheetRow $row): ?string => NationalId::inspect($row->id ?? $row->idText)->normalized, $rows);

        return array_values(array_unique(array_filter($ids)));
    }

    private function name(SheetRow $row, Person $person): ?SavedListDiffVerdict
    {
        if ($row->key === '' || $row->key === ArabicNormalizer::forSearch($person->full_name)) {
            return null;
        }
        // A name that fills the column may have been cut when the row was saved.
        $cut = mb_strlen((string) $row->name) >= SavedListPlan::LENGTHS['name'];

        return new SavedListDiffVerdict('name', (string) $row->name, $person->full_name,
            ['full_name' => $row->name], $cut ? $this->why('name_cut') : null);
    }

    /** @param  array<array-key, int>  $holders */
    private function nationalId(SheetRow $row, Person $person, array $holders): ?SavedListDiffVerdict
    {
        $stored = $person->national_id ?? $person->national_id_raw;
        if ($this->cells->digitCount($row->idText) === 0 || in_array($stored, [$row->id, $row->idText], true)) {
            return null;
        }
        $read = NationalId::inspect($row->id ?? $row->idText);
        $id = $read->status === IdStatus::Valid ? $read->normalized : null;
        if ($id !== null && $id === $stored) {
            return null;
        }
        $whyNot = match (true) {
            $id === null => $this->why('national_id'),
            ($holders[$id] ?? $person->getKey()) !== $person->getKey() => $this->why('national_id_taken'),
            default => null,
        };

        return new SavedListDiffVerdict('national_id', (string) $row->idText, $stored, ['national_id' => $id], $whyNot);
    }

    /**
     * A phone of the file that the person has in either place is no difference.
     *
     * @return list<SavedListDiffVerdict|null>
     */
    private function phones(SheetRow $row, Person $person): array
    {
        $written = PhoneNormalizer::extract($row->phoneText);
        $first = $written[0] ?? null;
        $second = PhoneNormalizer::extract($row->phoneSecondaryText)[0] ?? $written[1] ?? null;
        $stored = array_map(
            fn (?string $phone): ?string => $phone === null ? null : (PhoneNormalizer::normalize($phone) ?? $phone),
            [$person->phone_primary, $person->phone_secondary],
        );
        $difference = fn (string $field, ?string $phone, ?string $held): ?SavedListDiffVerdict => $phone === null || in_array($phone, $stored, true)
            ? null
            : new SavedListDiffVerdict($field, $phone, $held, [$field => $phone]);

        return [
            $difference('phone_primary', $first, $person->phone_primary),
            $second === $first ? null : $difference('phone_secondary', $second, $person->phone_secondary),
        ];
    }

    /**
     * @param  array{governorates: array<int, string>, sectors: array<int, array{0: string, 1: int}>, regions: array<int, array{0: string, 1: int}>, tasks: array<int, string>}  $maps
     * @return list<SavedListDiffVerdict|null> the governorate, the sector and the region
     */
    private function units(SheetRow $row, Person $person, array $maps): array
    {
        if ($row->governorateText === null && $row->sectorText === null && $row->regionText === null) {
            return [];
        }
        $governorates = $maps['governorates'];
        $sectors = array_map(fn (array $sector): string => $sector[0], $maps['sectors']);
        $regions = array_map(fn (array $region): string => $region[0], $maps['regions']);
        $ids = $this->lookups->resolve(
            $row->governorateText ?? ($governorates[$person->governorate_id ?? 0] ?? null), $row->sectorText, $row->regionText,
        );
        $governorate = $this->unit('governorate', $row->governorateText, $ids['governorate_id'], $person->governorate_id, $governorates);
        $sector = $this->unit('sector', $row->sectorText, $ids['sector_id'], $person->sector_id, $sectors);
        $region = $this->unit('region', $row->regionText, $ids['region_id'], $person->region_id, $regions);

        return [
            $this->fitting($governorate, $sector, $person->sector_id, 'sector', fn (int $id): bool => ($maps['sectors'][$person->sector_id][1] ?? 0) === $id),
            $this->fitting($sector, $region, $person->region_id, 'region', fn (int $id): bool => ($maps['regions'][$person->region_id][1] ?? 0) === $id),
            $region,
        ];
    }

    /** @param  array<int, string>  $names  id => name */
    private function unit(string $field, ?string $text, ?int $id, ?int $current, array $names): ?SavedListDiffVerdict
    {
        $held = $current === null ? null : ($names[$current] ?? null);
        if ($text === null || ($id !== null && $id === $current) || ($held !== null && $this->sameUnit($field, $text, $held))) {
            return null;
        }

        return new SavedListDiffVerdict($field, $text, $held, ["{$field}_id" => $id], $id === null ? $this->why($field) : null);
    }

    private function sameUnit(string $field, string $one, string $other): bool
    {
        $key = fn (string $name): string => $field === 'governorate'
            ? CaseImportLookups::governorateKey(ArabicNormalizer::forSearch($name))
            : ArabicNormalizer::forSearch($name);

        return $key($one) === $key($other);
    }

    /**
     * A unit cannot be changed while the one below it stays in another: unless the file replaces that one too, the
     * person's page is the place for it.
     *
     * @param  callable(int): bool  $fits
     */
    private function fitting(?SavedListDiffVerdict $upper, ?SavedListDiffVerdict $lower, ?int $held, string $below, callable $fits): ?SavedListDiffVerdict
    {
        $id = $upper === null ? null : ($upper->attributes["{$upper->field}_id"] ?? null);
        if ($upper === null || $id === null || $held === null || $lower?->canApply() === true || $fits((int) $id)) {
            return $upper;
        }

        return new SavedListDiffVerdict($upper->field, $upper->file, $upper->structure, $upper->attributes, $this->why("{$below}_outside"));
    }

    /**
     * @param  array<string, int>  $tasks  task text => id
     * @param  array<int, string>  $names  id => name
     */
    private function task(SheetRow $row, Person $person, array $tasks, array $names): ?SavedListDiffVerdict
    {
        $text = $row->taskText;
        $id = $tasks[(string) $text] ?? null;
        $held = $person->org_task_id === null ? null : ($names[$person->org_task_id] ?? null);
        if ($text === null || ($id !== null && $id === $person->org_task_id)
            || ($held !== null && ArabicNormalizer::forSearch($held) === ArabicNormalizer::forSearch($text))) {
            return null;
        }

        return new SavedListDiffVerdict('org_task', $text, $held, ['org_task_id' => $id], $id === null ? $this->why('org_task') : null);
    }

    /** A cell that says neither is left alone: there is nothing to adopt from it. */
    private function gender(SheetRow $row, Person $person): ?SavedListDiffVerdict
    {
        $value = CaseImportConverter::gender($row->genderText)->value;
        if ($value === null || $value === $person->gender?->value) {
            return null;
        }

        return new SavedListDiffVerdict('gender', Gender::from((string) $value)->label(), $person->gender?->label(), ['gender' => $value]);
    }

    private function why(string $key): string
    {
        return (string) __("saved_lists.why_not.{$key}");
    }
}
