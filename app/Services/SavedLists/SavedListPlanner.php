<?php

namespace App\Services\SavedLists;

use App\Enums\Permission;
use App\Enums\SheetNameRelation;
use App\Models\SavedListRow;
use App\Models\User;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Services\SheetCheck\SheetCandidateMatcher;
use App\Services\SheetCheck\SheetCellParser;
use App\Services\SheetCheck\SheetCheckException;
use App\Services\SheetCheck\SheetCheckOptions;
use App\Services\SheetCheck\SheetFileReader;
use App\Services\SheetCheck\SheetKnownEntity;
use App\Services\SheetCheck\SheetMatchEntity;
use App\Services\SheetCheck\SheetPeople;
use App\Services\SheetCheck\SheetPeopleFinder;
use App\Services\SheetCheck\SheetProfileColumns;
use App\Services\SheetCheck\SheetRow;
use App\Support\ArabicNormalizer;

/** Reads an upload and works out what saving it would do. Nothing is written. */
final class SavedListPlanner
{
    public function __construct(
        private readonly SheetFileReader $reader,
        private readonly SheetPeopleFinder $finder,
        private readonly SavedListRepository $repository,
        private readonly SavedListNameRules $rules,
        private readonly SavedListRowMatcher $rows,
        private readonly SavedListStrayRowMatcher $strays,
        private readonly SavedListDiffReader $differences,
        private readonly SheetCandidateMatcher $candidates,
        private readonly SheetCellParser $cells,
        private readonly CaseImportLookups $lookups,
    ) {}

    /**
     * @param  SheetCheckOptions  $options  the worksheet and the columns set by hand
     *
     * @throws SheetCheckException when the file cannot be read or is not the one the options name
     */
    public function plan(string $path, SheetCheckOptions $options, User $user): SavedListPlan
    {
        $hash = $this->hash($path, $options->fileHash);
        $file = $this->reader->read($path, new SheetCheckOptions(
            sheet: $options->sheet,
            columns: $options->columns,
            fileHash: $options->fileHash,
            profile: SheetProfileColumns::savedList(),
        ));
        $verdicts = $this->withDifferences($this->strays->apply($this->match($file->rows, $user)));

        return new SavedListPlan($hash, $file, $verdicts, SavedListPlan::tokenFor($hash, $file, $verdicts));
    }

    /**
     * What each row is to the registry. All of them are looked for in one pass.
     *
     * @param  array<int, SheetRow>  $rows
     * @return array<int, SavedListVerdict> under the keys of the rows
     */
    public function match(array $rows, User $user): array
    {
        if ($rows === []) {
            return [];
        }

        $people = $this->finder->find(array_values($rows), $user);
        $phones = $this->repository->phonesOf($this->personIds($rows, $people));
        $keys = array_filter(array_map(fn (SheetRow $row): string => $row->key, $rows), fn (string $key): bool => $key !== '');
        $deleted = $this->repository->deletedSearchNames(array_values(array_unique($keys)));

        return array_map(
            fn (SheetRow $row): SavedListVerdict => $this->rows->match($row, $people, $phones, $deleted),
            $rows,
        );
    }

    /** A saved row read again as the file wrote it. */
    public function storedRow(SavedListRow $row): SheetRow
    {
        $id = $this->cells->id($row->national_id_text);
        $governorate = $row->governorate_text;

        return new SheetRow(
            row: $row->row_number,
            serial: null,
            name: $row->name,
            key: ArabicNormalizer::forSearch($row->name ?? ''),
            id: $id['id'],
            idText: $id['text'],
            idState: $id['state'],
            governorateId: $governorate === null ? null : $this->lookups->resolve($governorate, null, null)['governorate_id'],
            date: $row->event_date?->format('Y-m-d'),
            phoneText: $row->phone_text,
            taskText: $row->task_text,
            dateText: $row->event_date_text,
            governorateText: $governorate,
            phoneSecondaryText: $row->phone_secondary_text,
            sectorText: $row->sector_text,
            regionText: $row->region_text,
            genderText: $row->gender_text,
            nameCut: array_intersect(['name', 'search_name'], $row->cut_fields ?? []) !== [],
        );
    }

    /**
     * @param  array<int, SavedListVerdict>  $verdicts
     * @return list<SavedListVerdict> in the same order
     */
    private function withDifferences(array $verdicts): array
    {
        $linked = [];
        foreach ($verdicts as $at => $verdict) {
            if ($verdict->personId !== null) {
                $linked[$at] = ['row' => $verdict->row, 'person' => $verdict->personId, 'source' => $verdict->source];
            }
        }
        foreach ($this->differences->read($linked) as $at => $found) {
            $verdicts[$at] = $verdicts[$at]->differing(array_column($found, 'field'));
        }

        return array_values($verdicts);
    }

    /**
     * Who the row may mean: the holders of its ID first, then the closest names.
     *
     * @return array{candidates: list<array{person_id: int, relation: SheetNameRelation|null, holds_id: bool, deleted: bool}>, outside: list<array{name: string|null, relation: SheetNameRelation|null, holds_id: bool}>, more: int}
     */
    public function lookAt(SheetRow $row, User $user): array
    {
        return $this->lookAtAll([$row], $user)[0];
    }

    /**
     * lookAt() for many rows with one pass over the registry.
     *
     * @param  array<int, SheetRow>  $rows
     * @return array<int, array{candidates: list<array{person_id: int, relation: SheetNameRelation|null, holds_id: bool, deleted: bool}>, outside: list<array{name: string|null, relation: SheetNameRelation|null, holds_id: bool}>, more: int}> under the keys of the rows
     */
    public function lookAtAll(array $rows, User $user): array
    {
        $people = $this->finder->find(array_values($rows), $user, true);
        $seesAid = $user->can(Permission::CaseStudiesView->value);

        return array_map(fn (SheetRow $row): array => $this->listed($row, $people, $seesAid), $rows);
    }

    /** @return array{candidates: list<array{person_id: int, relation: SheetNameRelation|null, holds_id: bool, deleted: bool}>, outside: list<array{name: string|null, relation: SheetNameRelation|null, holds_id: bool}>, more: int} */
    private function listed(SheetRow $row, SheetPeople $people, bool $seesAid): array
    {
        $candidates = [];
        $outside = [];

        foreach ($this->sorted($row, $people) as ['known' => $known, 'relation' => $relation, 'holds_id' => $holds]) {
            $entity = $known->entity;
            if (str_starts_with($entity->ref, 'p:')) {
                $shown = $seesAid || ! $relation?->tellsOfPayment() ? $relation : null;
                $candidates[] = ['person_id' => (int) $entity->personId, 'relation' => $shown, 'holds_id' => $holds, 'deleted' => $entity->deleted];
            } else {
                // Nothing of a record the user may not see leaves the server, not even how close its name is.
                $outside[] = ['name' => $entity->offerable ? $entity->name : null, 'relation' => $entity->offerable ? $relation : null, 'holds_id' => $holds];
            }
        }

        return ['candidates' => $candidates, 'outside' => $outside, 'more' => $people->more($row->key)];
    }

    /**
     * The columns of saved_list_rows that come from the file, each text cut to what its column keeps.
     *
     * @return array<string, mixed>
     */
    public function cut(SheetRow $row): array
    {
        $texts = [
            'name' => $row->name,
            'search_name' => $row->key,
            'national_id_text' => $row->idText,
            'phone_text' => $row->phoneText,
            'event_date_text' => $row->dateText,
            'task_text' => $row->taskText,
            'governorate_text' => $row->governorateText,
            'phone_secondary_text' => $row->phoneSecondaryText,
            'sector_text' => $row->sectorText,
            'region_text' => $row->regionText,
            'gender_text' => $row->genderText,
        ];
        $values = ['row_number' => $row->row, 'national_id' => $row->id, 'event_date' => $row->date];
        $cut = [];

        foreach ($texts as $column => $text) {
            $length = SavedListPlan::LENGTHS[$column];
            $values[$column] = $text === null ? null : mb_substr($text, 0, $length);
            if (mb_strlen((string) $text) > $length) {
                $cut[] = $column;
            }
        }

        return $values + ['cut_fields' => $cut === [] ? null : $cut];
    }

    private function hash(string $path, ?string $expected): string
    {
        $hash = hash_file('sha256', $path) ?: throw SheetCheckException::unreadable();

        if ($expected !== null && ! hash_equals($expected, $hash)) {
            throw SheetCheckException::changed();
        }

        return $hash;
    }

    /**
     * The people whose phone may decide a row: those with its exact name and the holders of its ID.
     *
     * @param  array<int, SheetRow>  $rows
     * @return list<int>
     */
    private function personIds(array $rows, SheetPeople $people): array
    {
        $ids = [];
        foreach ($rows as $row) {
            $holders = $row->id === null ? [] : $people->holders($row->id);
            foreach ([...$this->rules->exactLiving($row->key, $people), ...$holders] as $known) {
                if (str_starts_with($known->entity->ref, 'p:')) {
                    $ids[(int) $known->entity->personId] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /** @return list<array{known: SheetKnownEntity, relation: SheetNameRelation|null, holds_id: bool}> */
    private function sorted(SheetRow $row, SheetPeople $people): array
    {
        $matches = $this->candidates->matches($row, $row->key, $people);
        $relations = array_map(fn (SheetMatchEntity $match): SheetNameRelation => $match->relation, $matches);
        $holders = [];
        foreach ($row->id === null ? [] : $people->holders($row->id) as $known) {
            $holders[$known->entity->ref] = true;
        }

        $found = [];
        foreach (array_keys($relations + $holders) as $ref) {
            $found[] = ['known' => $people->get($ref), 'relation' => $relations[$ref] ?? null, 'holds_id' => isset($holders[$ref])];
        }

        $order = fn (array $one): array => [(int) ! $one['holds_id'], $one['relation']?->rank() ?? PHP_INT_MAX];
        usort($found, fn (array $a, array $b): int => $order($a) <=> $order($b));

        return $found;
    }
}
