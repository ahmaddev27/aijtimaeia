<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetNameRelation;

/**
 * The comparison of the sheet's names with the names in memory. Paid people are compared with every name of the sheet,
 * everybody else only with the names nobody has exactly.
 */
final class SheetNameFinder
{
    public function __construct(private readonly SheetNameMatcher $matcher) {}

    /**
     * @param  list<string>  $keys  distinct names of the sheet
     * @param  array<string, string>  $names  ref => the living names, one per line
     * @param  array<string, list<string>>  $frozen  ref => names frozen in paid records
     * @param  array<string, true>  $paid  by ref
     * @param  bool  $nearForEveryName  also look for near names of a name that somebody has exactly
     */
    public function find(array $keys, array $names, array $frozen, array $paid, bool $nearForEveryName = false): SheetRelatedPeople
    {
        $found = new SheetRelatedPeople;
        $index = new SheetNameIndex($this->matcher, $keys);
        $this->paid($found, $index, $names, $frozen, $paid);
        $held = $this->exact($found, $index, $names);

        $rest = array_values(array_filter($keys, fn (string $key): bool => $nearForEveryName || ! isset($held[$key])));
        if ($rest !== []) {
            $this->near($found, new SheetNameIndex($this->matcher, $rest), $names, $paid);
        }

        return $found;
    }

    /**
     * Every relation and «similar». A paid person without a living name is deleted and never found by name.
     *
     * @param  array<string, string>  $names
     * @param  array<string, list<string>>  $frozen
     * @param  array<string, true>  $paid
     */
    private function paid(SheetRelatedPeople $found, SheetNameIndex $index, array $names, array $frozen, array $paid): void
    {
        foreach (array_keys(array_intersect_key($paid, $names)) as $ref) {
            foreach ([...explode("\n", $names[$ref]), ...($frozen[$ref] ?? [])] as $name) {
                foreach ($index->exact($name) as $key) {
                    $found->add($key, $ref);
                }

                $words = $this->matcher->words($name);
                foreach ($index->proposals($words) as $key) {
                    if ($this->matcher->relationOfWords($index->words($key), $words) !== null || $this->matcher->similar($key, $name)) {
                        $found->add($key, $ref);
                    }
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $names
     * @return array<array-key, true> the names of the sheet that a registry person has exactly
     */
    private function exact(SheetRelatedPeople $found, SheetNameIndex $index, array $names): array
    {
        $held = [];
        foreach ($names as $ref => $joined) {
            foreach (explode("\n", $joined) as $name) {
                foreach ($index->exact($name) as $key) {
                    $found->add($key, $ref);
                    if (str_starts_with($ref, 'p:')) {
                        $held[$key] = true;
                    }
                }
            }
        }

        return $held;
    }

    /**
     * Relations 2 to 5 with the people who were not paid.
     *
     * @param  array<string, string>  $names
     * @param  array<string, true>  $paid
     */
    private function near(SheetRelatedPeople $found, SheetNameIndex $index, array $names, array $paid): void
    {
        foreach ($names as $ref => $joined) {
            if (isset($paid[$ref])) {
                continue;
            }

            [$closest, $own] = $this->relations($index, explode("\n", $joined));
            foreach ($closest as $key => $relation) {
                if (! $found->has((string) $key, $ref)) {
                    $found->addNear((string) $key, $ref, $relation, isset($own[$key]));
                }
            }
        }
    }

    /**
     * How one person stands to the names of the sheet.
     *
     * @param  list<string>  $names  of the person
     * @return array{array<array-key, SheetNameRelation>, array<array-key, true>} the closest relation, and the names that read as their own
     */
    private function relations(SheetNameIndex $index, array $names): array
    {
        $closest = [];
        $own = [];
        foreach ($names as $name) {
            $words = $this->matcher->words($name);
            foreach ($index->proposals($words) as $key) {
                $relation = $this->matcher->relationOfWords($index->words($key), $words);
                if ($relation === null) {
                    continue;
                }

                if (! isset($closest[$key]) || $relation->rank() < $closest[$key]->rank()) {
                    $closest[$key] = $relation;
                }

                if ($this->matcher->ownWords($relation, $index->words($key), $words)) {
                    $own[$key] = true;
                }
            }
        }

        return [$closest, $own];
    }
}
