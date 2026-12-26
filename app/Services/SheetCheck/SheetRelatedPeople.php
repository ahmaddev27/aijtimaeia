<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetNameRelation;

/** For each name of the sheet, the people worth looking at, while they are collected. */
final class SheetRelatedPeople
{
    /** @var array<array-key, array<string, true>> */
    private array $refs = [];

    /** @var array<array-key, array<int, list<string>>> a name => how close => near registry people */
    private array $near = [];

    /** @var array<array-key, int> a name => how many near registry people it has */
    private array $seen = [];

    public function add(string $key, string $ref): void
    {
        $this->refs[$key][$ref] = true;
    }

    public function has(string $key, string $ref): bool
    {
        return isset($this->refs[$key][$ref]);
    }

    /**
     * For people who were not paid: no more are kept than can be offered, the closest first, the rest is only counted.
     * Humanitarian people are all kept, because whether they may be counted depends on the user.
     *
     * @param  bool  $own  the name reads as this person's own: they come before every relative, who may share more words
     */
    public function addNear(string $key, string $ref, SheetNameRelation $relation, bool $own): void
    {
        if (! str_starts_with($ref, 'p:')) {
            $this->add($key, $ref);

            return;
        }

        $place = $relation->rank() + ($own ? 0 : count(SheetNameRelation::cases()));
        $this->seen[$key] = ($this->seen[$key] ?? 0) + 1;
        if (count($this->near[$key][$place] ?? []) < SheetCandidateMatcher::UNPAID_LIMIT) {
            $this->near[$key][$place][] = $ref;
        }
    }

    /** @return array<array-key, list<string>> */
    public function refs(): array
    {
        $refs = array_map(array_keys(...), $this->refs);
        foreach ($this->near as $key => $byPlace) {
            ksort($byPlace);
            $closest = array_slice(array_merge(...$byPlace), 0, SheetCandidateMatcher::UNPAID_LIMIT);
            $refs[$key] = [...($refs[$key] ?? []), ...$closest];
        }

        return $refs;
    }

    /** @return array<array-key, int> a name => how many near registry people were left out */
    public function more(): array
    {
        return array_map(fn (int $seen): int => max(0, $seen - SheetCandidateMatcher::UNPAID_LIMIT), $this->seen);
    }
}
