<?php

namespace App\Services\SavedLists;

use App\Enums\SheetNameRelation;
use App\Services\SheetCheck\SheetCandidateMatcher;
use App\Services\SheetCheck\SheetNameIndex;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Services\SheetCheck\SheetRow;
use App\Support\PhoneNormalizer;

/**
 * A person written twice in one file must not be added twice: every row that is to be added is compared with the
 * earlier ones. The names are found through an index, never each row against every row.
 */
final class SavedListRepeatMatcher
{
    public function __construct(
        private readonly SheetNameMatcher $names,
        private readonly SheetCandidateMatcher $candidates,
        private readonly SavedListNameRules $rules,
    ) {}

    /**
     * @param  array<int, SheetRow>  $rows  the rows to be added, in the order of the file
     * @return array<int, int|null> the same keys => the key of the first row of that person, null when in doubt
     */
    public function group(array $rows): array
    {
        $keys = array_map(fn (SheetRow $row): string => $row->key, $rows);
        $index = new SheetNameIndex($this->names, array_values(array_unique($keys)));
        $byId = [];
        $byName = [];
        $groups = [];

        foreach ($rows as $at => $row) {
            $groups[$at] = $this->firstOf($at, $rows, $index, $byId, $byName);
            if ($groups[$at] !== $at) {
                continue;
            }
            $byName[$row->key][] = $at;
            $id = $this->rules->soundId($row);
            if ($id !== null) {
                $byId[$id] = $at;
            }
        }

        return $groups;
    }

    /**
     * @param  array<int, SheetRow>  $rows
     * @param  array<array-key, int>  $byId  a sound ID => the first row that has it
     * @param  array<array-key, list<int>>  $byName  a name => the first rows that have it
     */
    private function firstOf(int $at, array $rows, SheetNameIndex $index, array $byId, array $byName): ?int
    {
        $row = $rows[$at];
        $id = $this->rules->soundId($row);
        $holder = $id === null ? null : ($byId[$id] ?? null);
        if ($holder !== null) {
            return $this->candidates->sameName($row->key, $rows[$holder]->key) ? $holder : null;
        }

        $twin = array_find($byName[$row->key] ?? [], fn (int $first): bool => $this->sameDetails($row, $rows[$first]));
        if ($twin !== null) {
            return $twin;
        }

        return $this->namedBefore($row, $rows, $index, $byName) ? null : $at;
    }

    /** Under one name, two IDs or two phones that have nothing in common may be two people. */
    private function sameDetails(SheetRow $row, SheetRow $earlier): bool
    {
        $mine = PhoneNormalizer::extract($row->phoneText);
        $theirs = PhoneNormalizer::extract($earlier->phoneText);

        return ! $this->rules->idsDiffer($this->rules->soundId($row), $this->rules->soundId($earlier))
            && ($mine === [] || $theirs === [] || array_intersect($mine, $theirs) !== []);
    }

    /**
     * @param  array<int, SheetRow>  $rows
     * @param  array<array-key, list<int>>  $byName
     */
    private function namedBefore(SheetRow $row, array $rows, SheetNameIndex $index, array $byName): bool
    {
        foreach ([...$index->exact($row->key), ...$index->proposals($index->words($row->key))] as $key) {
            foreach ($byName[$key] ?? [] as $first) {
                if ($this->mayRepeat($row, $rows[$first])) {
                    return true;
                }
            }
        }

        return false;
    }

    private function mayRepeat(SheetRow $row, SheetRow $earlier): bool
    {
        $near = match ($this->names->relation($row->key, $earlier->key)) {
            SheetNameRelation::Exact, SheetNameRelation::SameWords,
            SheetNameRelation::Spelling, SheetNameRelation::Contained => true,
            SheetNameRelation::FirstLast => array_slice($this->names->words($row->key), 1, 1) === array_slice($this->names->words($earlier->key), 1, 1),
            default => false,
        };

        return $near && ! $this->rules->toldApart($row, $this->rules->soundId($earlier), [$earlier->key]);
    }
}
