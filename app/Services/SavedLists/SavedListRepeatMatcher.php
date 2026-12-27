<?php

namespace App\Services\SavedLists;

use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Enums\SheetNameRelation;
use App\Services\SheetCheck\SheetCandidateMatcher;
use App\Services\SheetCheck\SheetNameIndex;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Services\SheetCheck\SheetRow;

/**
 * A person written twice in one file must not be added twice: every row that would be added is compared with the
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
     * @param  list<SavedListVerdict>  $verdicts  in the order of the file
     * @return list<SavedListVerdict> the same, but an added row that repeats an earlier one is tied to it or waits
     */
    public function apply(array $verdicts): array
    {
        $added = array_filter($verdicts, fn (SavedListVerdict $verdict): bool => $verdict->outcome === SavedListVerdict::ADD);
        $keys = array_map(fn (SavedListVerdict $verdict): string => $verdict->row->key, $added);
        $index = new SheetNameIndex($this->names, array_values(array_unique($keys)));
        $byId = [];
        $byName = [];

        foreach ($added as $at => $verdict) {
            $row = $verdict->row;
            $repeat = $this->repeat($row, $index, $byId, $byName);
            if ($repeat !== null) {
                $verdicts[$at] = $repeat;

                continue;
            }

            $byName[$row->key][] = $row;
            $id = $this->rules->soundId($row);
            if ($id !== null) {
                $byId[$id] = $row;
            }
        }

        return array_values($verdicts);
    }

    /**
     * What the row becomes when an earlier added row is the same person, or may be.
     *
     * @param  array<array-key, SheetRow>  $byId  a sound ID => the added row that has it
     * @param  array<array-key, list<SheetRow>>  $byName  a name => the added rows that have it
     */
    private function repeat(SheetRow $row, SheetNameIndex $index, array $byId, array $byName): ?SavedListVerdict
    {
        $id = $this->rules->soundId($row);
        $first = $id === null ? null : ($byId[$id] ?? null);
        if ($first !== null && $this->candidates->sameName($row->key, $first->key)) {
            return new SavedListVerdict($row, SavedListVerdict::SAME, source: SavedListLinkSource::Id, sameAsRow: $first->row);
        }

        return $first !== null || $this->namedBefore($row, $index, $byName)
            ? new SavedListVerdict($row, SavedListVerdict::WAIT, reason: SavedListWaitReason::RepeatedInFile)
            : null;
    }

    /** @param  array<array-key, list<SheetRow>>  $byName */
    private function namedBefore(SheetRow $row, SheetNameIndex $index, array $byName): bool
    {
        foreach ([...$index->exact($row->key), ...$index->proposals($index->words($row->key))] as $key) {
            foreach ($byName[$key] ?? [] as $earlier) {
                if ($this->mayRepeat($row, $earlier)) {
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
