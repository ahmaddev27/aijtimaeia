<?php

namespace App\Services\SheetCheck;

use App\Models\User;
use App\Repositories\Contracts\SheetCheckRepository;
use App\Support\ArabicNormalizer;
use stdClass;

/**
 * Everything the check reads, in a number of statements that does not grow with the rows of the sheet. No name of the
 * sheet ever reaches the database: the names are compared here.
 */
final class SheetPeopleFinder
{
    public function __construct(
        private readonly SheetCheckRepository $repository,
        private readonly SheetPoolFinder $pools,
        private readonly SheetNameFinder $names,
        private readonly SheetEntityFinder $entities,
    ) {}

    /**
     * @param  list<SheetRow>  $rows
     * @param  bool  $nearForEveryName  also look for near names of a name that somebody has exactly
     */
    public function find(array $rows, User $user, bool $nearForEveryName = false): SheetPeople
    {
        if ($rows === []) {
            return new SheetPeople;
        }

        $ids = $this->ids($rows);
        $studies = $this->repository->paidStudies();
        $cases = $this->repository->paidExternalCases();
        $pool = $this->pools->find($ids, array_values(array_unique(array_map(fn (stdClass $case): int => (int) $case->external_person_id, $cases))));

        [$paid, $frozen, $frozenIds] = $this->recipients($studies, $cases, $pool);
        $found = $this->names->find($this->keys($rows, $pool), $pool->names, $frozen, $paid, $nearForEveryName);
        $related = $found->refs();
        $holders = array_intersect_key($pool->idHolders, array_flip($ids));
        $frozenHolders = array_intersect_key($frozenIds, array_flip($ids));

        $refs = array_merge([], ...array_values($related), ...array_values($holders), ...array_values($frozenHolders));
        $known = $this->entities->find(array_values(array_unique($refs)), $pool, $frozen, $user);

        return new SheetPeople($known, $related, $holders, $frozenHolders, $found->more());
    }

    /**
     * @param  list<SheetRow>  $rows
     * @return list<string>
     */
    private function ids(array $rows): array
    {
        $ids = array_map(fn (SheetRow $row): string => (string) $row->id, $rows);

        return array_values(array_unique(array_filter($ids, fn (string $id): bool => $id !== '')));
    }

    /**
     * The names to look for: those of the rows, and for a row with an ID only, the name of whoever holds it.
     *
     * @param  list<SheetRow>  $rows
     * @return list<string>
     */
    private function keys(array $rows, SheetPoolPeople $pool): array
    {
        $keys = [];
        foreach ($rows as $row) {
            if ($row->key !== '') {
                $keys[] = $row->key;

                continue;
            }

            foreach ($pool->idHolders[(string) $row->id] ?? [] as $ref) {
                $keys[] = $pool->holderKeys[$ref] ?? '';
            }
        }

        return array_values(array_unique(array_filter($keys, fn (string $key): bool => $key !== '')));
    }

    /**
     * Who was paid, and what their paid records say about them.
     *
     * @param  list<stdClass>  $studies
     * @param  list<stdClass>  $cases
     * @return array{array<string, true>, array<string, list<string>>, array<array-key, list<string>>} paid refs, ref => names, ID => refs
     */
    private function recipients(array $studies, array $cases, SheetPoolPeople $pool): array
    {
        $records = [
            ...array_map(fn (stdClass $study): array => [SheetPoolPeople::personRef((int) $study->person_id), $study], $studies),
            ...array_map(fn (stdClass $case): array => [$pool->externalRefs[(int) $case->external_person_id], $case], $cases),
        ];

        $paid = $names = $ids = [];
        foreach ($records as [$ref, $record]) {
            $paid[$ref] = true;
            // A JSON null comes back from MySQL as the word itself.
            $name = $record->full_name === 'null' ? '' : ArabicNormalizer::forSearch($record->full_name);
            if ($name !== '') {
                $names[$ref][$name] = $name;
            }

            if (preg_match('/^\d{9}$/', (string) $record->national_id) === 1) {
                $ids[(string) $record->national_id][$ref] = $ref;
            }
        }

        return [$paid, array_map(array_values(...), $names), array_map(array_values(...), $ids)];
    }
}
