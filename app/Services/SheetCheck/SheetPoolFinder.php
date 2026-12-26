<?php

namespace App\Services\SheetCheck;

use App\Repositories\Contracts\SheetCheckRepository;
use App\Support\NationalId;
use stdClass;

/** The passes over both registries: every living name, and who holds the IDs of the sheet. */
final class SheetPoolFinder
{
    private const STEP = 5000;

    public function __construct(private readonly SheetCheckRepository $repository) {}

    /**
     * @param  list<string>  $ids  the IDs of the sheet
     * @param  list<int>  $paidExternalIds  humanitarian people with a paid case
     */
    public function find(array $ids, array $paidExternalIds): SheetPoolPeople
    {
        $pool = new SheetPoolPeople;
        $this->registry($pool);
        $living = $this->externalPass();
        $byId = $this->repository->externalPersonsByNationalIds($ids);
        $persons = $this->identify($pool, $ids, [...$living, ...$byId, ...$this->repository->externalPersonsByIds($paidExternalIds)]);

        foreach ($living as $external) {
            $pool->addNames($pool->externalRefs[(int) $external->id], [(string) $external->search_name]);
        }

        $this->holders($pool, $ids, $persons, $byId);

        return $pool;
    }

    private function registry(SheetPoolPeople $pool): void
    {
        $after = 0;
        do {
            $rows = $this->repository->registryNames($after, self::STEP);
            foreach ($rows as $row) {
                $after = (int) $row->id;
                if ($row->national_id_raw !== null) {
                    $pool->rawIds[(string) $row->national_id_raw][] = $after;
                }

                if ($row->deleted_at === null) {
                    $pool->addNames(SheetPoolPeople::personRef($after), SheetPoolPeople::namesOf($row));
                }
            }
        } while (count($rows) === self::STEP);
    }

    /** @return list<stdClass> */
    private function externalPass(): array
    {
        $after = 0;
        $all = [];
        do {
            $rows = $this->repository->externalNames($after, self::STEP);
            foreach ($rows as $row) {
                $after = (int) $row->id;
                $all[] = $row;
            }
        } while (count($rows) === self::STEP);

        return $all;
    }

    /**
     * Gives every humanitarian person their ref: the registry person with the same ID, else their own.
     *
     * @param  list<string>  $ids
     * @param  list<stdClass>  $externals
     * @return list<stdClass> the registry people who hold an ID of the sheet or of a humanitarian person
     */
    private function identify(SheetPoolPeople $pool, array $ids, array $externals): array
    {
        $nationalIds = [...$ids, ...array_map(fn (stdClass $external): string => (string) $external->national_id, $externals)];
        $persons = $this->repository->personsByNationalIds(array_values(array_unique($nationalIds)));
        $registry = [];
        foreach ($persons as $person) {
            $registry[(string) $person->national_id] = (int) $person->id;
        }

        foreach ($externals as $external) {
            $id = (int) $external->id;
            if (! isset($pool->externalRefs[$id])) {
                $nationalId = (string) $external->national_id;
                $personId = $registry[$nationalId] ?? $this->byRawId($pool, $nationalId)[0] ?? null;
                $ref = $personId === null ? 'e:'.$id : SheetPoolPeople::personRef($personId);
                $pool->externalRefs[$id] = $ref;
                $pool->externalIds[$ref][] = $id;
            }
        }

        return $persons;
    }

    /**
     * @param  list<string>  $ids
     * @param  list<stdClass>  $persons
     * @param  list<stdClass>  $externals  found by an ID of the sheet
     */
    private function holders(SheetPoolPeople $pool, array $ids, array $persons, array $externals): void
    {
        $wanted = array_fill_keys($ids, true);
        foreach ($persons as $person) {
            if (isset($wanted[(string) $person->national_id])) {
                $pool->addHolder((string) $person->national_id, SheetPoolPeople::personRef((int) $person->id), (string) $person->search_name);
            }
        }

        $this->rawHolders($pool, $ids);

        foreach ($externals as $external) {
            $pool->addHolder((string) $external->national_id, $pool->externalRefs[(int) $external->id], (string) $external->search_name);
        }
    }

    /** @param  list<string>  $ids */
    private function rawHolders(SheetPoolPeople $pool, array $ids): void
    {
        $holders = [];
        foreach ($ids as $id) {
            foreach ($this->byRawId($pool, $id) as $personId) {
                $holders[$personId] = $id;
            }
        }

        foreach ($this->repository->personsByIds(array_keys($holders)) as $person) {
            $pool->addHolder($holders[(int) $person->id], SheetPoolPeople::personRef((int) $person->id), (string) $person->search_name);
        }
    }

    /** @return list<int> the registry people whose ID is only kept as raw text */
    private function byRawId(SheetPoolPeople $pool, string $id): array
    {
        return array_merge(...array_map(fn (string $raw): array => $pool->rawIds[$raw] ?? [], $this->rawForms($id)));
    }

    /** @return non-empty-list<string> the ID as raw text may hold it: spreadsheets drop the zeros in front */
    private function rawForms(string $id): array
    {
        $short = ltrim($id, '0');
        $lostZeros = $short !== $id && in_array(strlen($short), [7, 8], true) && NationalId::hasValidChecksum($id);

        return $lostZeros ? [$id, $short] : [$id];
    }
}
