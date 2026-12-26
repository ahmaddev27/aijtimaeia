<?php

namespace App\Services\SheetCheck;

use App\Support\ArabicNormalizer;
use stdClass;

/**
 * Who is who across the two registries, and the names they can be found by, for the length of one check. The same ID
 * in both is one person («p:»); the names are kept as one string per person, which keeps the registry small in memory.
 */
final class SheetPoolPeople
{
    /** @var array<string, string> ref => the living names, current first, one per line */
    public array $names = [];

    /** @var array<array-key, list<int>> a raw ID => the registry people who hold it */
    public array $rawIds = [];

    /** @var array<int, string> external person id => ref */
    public array $externalRefs = [];

    /** @var array<string, list<int>> ref => the external people merged into it */
    public array $externalIds = [];

    /** @var array<array-key, list<string>> an ID of the sheet => the refs that hold it */
    public array $idHolders = [];

    /** @var array<string, string> ref of an ID holder => the current name, deleted people included */
    public array $holderKeys = [];

    public static function personRef(int $id): string
    {
        return 'p:'.$id;
    }

    /** @return list<string> the current name of a registry row and its other spellings, as search keys */
    public static function namesOf(stdClass $person): array
    {
        $others = json_decode((string) ($person->other_names ?? ''), true);
        $keys = [(string) $person->search_name];
        foreach (is_array($others) ? $others : [] as $other) {
            $keys[] = ArabicNormalizer::forSearch($other);
        }

        return array_values(array_unique(array_filter($keys, fn (string $key): bool => $key !== '')));
    }

    /** @param  list<string>  $names */
    public function addNames(string $ref, array $names): void
    {
        if ($names !== []) {
            $joined = implode("\n", $names);
            $this->names[$ref] = isset($this->names[$ref]) ? $this->names[$ref]."\n".$joined : $joined;
        }
    }

    /** @return list<string> */
    public function names(string $ref): array
    {
        return isset($this->names[$ref]) ? explode("\n", $this->names[$ref]) : [];
    }

    public function addHolder(string $id, string $ref, ?string $currentName): void
    {
        if (! in_array($ref, $this->idHolders[$id] ?? [], true)) {
            $this->idHolders[$id][] = $ref;
        }

        if ($currentName !== null && $currentName !== '') {
            $this->holderKeys[$ref] ??= $currentName;
        }
    }
}
