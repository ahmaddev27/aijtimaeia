<?php

namespace App\Services\SavedLists;

use App\Enums\SavedListWaitReason;
use App\Services\SheetCheck\SheetCellParser;
use App\Services\SheetCheck\SheetRow;
use App\Support\PhoneNormalizer;

/**
 * Below a list stand signatures and notes, and some of them read like names. A row that says nothing but a name is
 * added only as far as the list itself is written like that.
 */
final class SavedListStrayRowMatcher
{
    /** More names than this at the end belong to the list: nobody signs with so many. */
    private const FEW = 20;

    public function __construct(private readonly SheetCellParser $cells) {}

    /**
     * @param  list<SavedListVerdict>  $verdicts
     * @return list<SavedListVerdict> in the same order
     */
    public function apply(array $verdicts): array
    {
        foreach ($this->strays($verdicts) as $at => $verdict) {
            if ($verdict->outcome === SavedListVerdict::ADD) {
                $verdicts[$at] = new SavedListVerdict($verdict->row, SavedListVerdict::WAIT, reason: SavedListWaitReason::NameOnly);
            }
        }

        return array_values($verdicts);
    }

    /**
     * @param  list<SavedListVerdict>  $verdicts
     * @return array<int, SavedListVerdict>
     */
    private function strays(array $verdicts): array
    {
        $bare = array_filter($verdicts, fn (SavedListVerdict $verdict): bool => $this->saysOnlyName($verdict->row));
        $last = array_key_last(array_diff_key($verdicts, $bare));
        if ($last === null) {
            return [];
        }
        if ($this->isNumbered($verdicts)) {
            return $bare;
        }
        $behind = array_filter($bare, fn (int $at): bool => $at > $last, ARRAY_FILTER_USE_KEY);

        return count($behind) <= self::FEW ? $behind : [];
    }

    /** The task does not count: beside a signer stands the role they sign in. */
    private function saysOnlyName(SheetRow $row): bool
    {
        return $this->cells->digitCount($row->serial) === 0
            && $this->cells->digitCount($row->idText) === 0
            && PhoneNormalizer::extract($row->phoneText) === []
            && $row->date === null
            && $row->governorateId === null;
    }

    /** @param  list<SavedListVerdict>  $verdicts */
    private function isNumbered(array $verdicts): bool
    {
        $numbered = array_filter($verdicts, fn (SavedListVerdict $verdict): bool => $this->cells->digitCount($verdict->row->serial) > 0);

        return 2 * count($numbered) > count($verdicts);
    }
}
