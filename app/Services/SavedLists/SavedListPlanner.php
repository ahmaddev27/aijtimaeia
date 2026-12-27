<?php

namespace App\Services\SavedLists;

use App\Enums\Permission;
use App\Enums\SavedListKind;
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
        private readonly SavedListRepeatMatcher $repeats,
        private readonly SheetCandidateMatcher $candidates,
        private readonly SheetCellParser $cells,
        private readonly CaseImportLookups $lookups,
    ) {}

    /**
     * @param  SheetCheckOptions  $options  the worksheet and the columns set by hand; the profile is that of the kind
     *
     * @throws SheetCheckException when the file cannot be read or is not the one the options name
     */
    public function plan(string $path, SavedListKind $kind, SheetCheckOptions $options, User $user): SavedListPlan
    {
        $hash = $this->hash($path, $options->fileHash);
        $file = $this->reader->read($path, new SheetCheckOptions(
            sheet: $options->sheet,
            columns: $options->columns,
            fileHash: $options->fileHash,
            profile: SheetProfileColumns::savedList($kind),
        ));
        $verdicts = $this->verdicts($file->rows, $user);

        return new SavedListPlan($hash, $file, $verdicts, SavedListPlan::tokenFor($hash, $file, $kind, $verdicts));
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
        );
    }

    /**
     * Who the row may mean: the holders of its ID first, then the closest names.
     *
     * @return array{candidates: list<array{person_id: int, relation: SheetNameRelation|null, holds_id: bool, deleted: bool}>, outside: list<array{name: string|null, relation: SheetNameRelation|null, holds_id: bool}>, more: int}
     */
    public function lookAt(SheetRow $row, User $user): array
    {
        $people = $this->finder->find([$row], $user, true);
        $seesAid = $user->can(Permission::CaseStudiesView->value);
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
     * @param  list<SheetRow>  $rows
     * @return list<SavedListVerdict>
     */
    private function verdicts(array $rows, User $user): array
    {
        if ($rows === []) {
            return [];
        }

        $people = $this->finder->find($rows, $user);
        $phones = $this->repository->phonesOf($this->personIds($rows, $people));
        $keys = array_filter(array_map(fn (SheetRow $row): string => $row->key, $rows), fn (string $key): bool => $key !== '');
        $deleted = $this->repository->deletedSearchNames(array_values(array_unique($keys)));

        $verdicts = array_map(
            fn (SheetRow $row): SavedListVerdict => $this->rows->match($row, $people, $phones, $deleted),
            $rows,
        );

        return $this->repeats->apply($this->strays->apply($verdicts));
    }

    /**
     * The people whose phone may decide a row: those with its exact name and the holders of its ID.
     *
     * @param  list<SheetRow>  $rows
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
