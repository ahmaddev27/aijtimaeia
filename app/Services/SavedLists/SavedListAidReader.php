<?php

namespace App\Services\SavedLists;

use App\Models\User;
use App\Repositories\Contracts\SheetCheckRepository;
use App\Services\SheetCheck\SheetReceiptReader;
use stdClass;

/**
 * The aid paid to the people of a list: how often and when, never how much. The same reads as the sheet check, in a
 * number of statements that does not grow with the people.
 */
class SavedListAidReader
{
    public function __construct(
        private readonly SheetCheckRepository $repository,
        private readonly SheetReceiptReader $receipts,
    ) {}

    /**
     * The caller decides whether this user may see aid at all; here only the humanitarian cases are filtered.
     *
     * @param  list<int>  $personIds
     * @return array<int, array{count: int, last_date: string|null, hidden: bool}> an entry for every person asked; last_date is Y-m-d
     */
    public function summaries(array $personIds, User $user): array
    {
        if ($personIds === []) {
            return [];
        }

        $studies = $this->grouped($this->repository->studiesOf($personIds), 'person_id');
        $cases = $this->casesByPerson($personIds);

        $summaries = [];
        foreach ($personIds as $id) {
            $answer = $this->receipts->of($studies[$id] ?? [], $cases[$id] ?? [], $user);
            $receipts = $answer['receipts'];
            $summaries[$id] = [
                'count' => count($receipts),
                'last_date' => $receipts === [] ? null : $receipts[array_key_last($receipts)]->date,
                'hidden' => $answer['hidden'],
            ];
        }

        return $summaries;
    }

    /**
     * A humanitarian case belongs to the registry person who has the same ID.
     *
     * @param  list<int>  $personIds
     * @return array<int, list<stdClass>> by person id
     */
    private function casesByPerson(array $personIds): array
    {
        $ids = [];
        foreach ($this->repository->personsByIds($personIds) as $person) {
            $nationalId = (string) ($person->national_id ?? $person->national_id_raw);
            if (preg_match('/^\d{9}$/', $nationalId) === 1) {
                $ids[(int) $person->id] = $nationalId;
            }
        }

        $externals = $this->repository->externalPersonsByNationalIds(array_values(array_unique($ids)));
        $cases = $this->grouped($this->repository->externalCasesOf(array_map(fn (stdClass $external): int => (int) $external->id, $externals)), 'external_person_id');
        $twins = $this->grouped($externals, 'national_id');

        return array_map(fn (string $nationalId): array => array_merge([], ...array_map(
            fn (stdClass $external): array => $cases[(int) $external->id] ?? [],
            $twins[$nationalId] ?? [],
        )), $ids);
    }

    /**
     * @param  list<stdClass>  $rows
     * @return array<array-key, list<stdClass>>
     */
    private function grouped(array $rows, string $column): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $groups[$row->{$column}][] = $row;
        }

        return $groups;
    }
}
