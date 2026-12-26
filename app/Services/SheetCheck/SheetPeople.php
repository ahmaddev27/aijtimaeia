<?php

namespace App\Services\SheetCheck;

/**
 * What the finder knows about the people a sheet may mean. It only says who is worth looking at: the relations and the
 * decisions belong to the resolver.
 */
final readonly class SheetPeople
{
    /**
     * @param  array<string, SheetKnownEntity>  $known  by ref
     * @param  array<array-key, list<string>>  $related  a name of the sheet => the refs whose names relate to it
     * @param  array<array-key, list<string>>  $idHolders  an ID of the sheet => the refs that hold it
     * @param  array<array-key, list<string>>  $frozenIdHolders  an ID of the sheet => the paid people whose records were frozen with it
     * @param  array<array-key, int>  $more  a name of the sheet => near unpaid people left out of $related
     */
    public function __construct(
        private array $known = [],
        private array $related = [],
        private array $idHolders = [],
        private array $frozenIdHolders = [],
        private array $more = [],
    ) {}

    public function get(string $ref): SheetKnownEntity
    {
        return $this->known[$ref];
    }

    /** @return list<SheetKnownEntity> */
    public function related(string $key): array
    {
        return $this->all($this->related[$key] ?? []);
    }

    /** @return list<SheetKnownEntity> */
    public function holders(string $id): array
    {
        return $this->all($this->idHolders[$id] ?? []);
    }

    /** @return list<SheetKnownEntity> */
    public function frozenHolders(string $id): array
    {
        return $this->all($this->frozenIdHolders[$id] ?? []);
    }

    public function more(string $key): int
    {
        return $this->more[$key] ?? 0;
    }

    /**
     * @param  list<string>  $refs
     * @return list<SheetKnownEntity>
     */
    private function all(array $refs): array
    {
        return array_map($this->get(...), $refs);
    }
}
