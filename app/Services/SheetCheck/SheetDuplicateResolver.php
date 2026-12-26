<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckStatus;
use App\Enums\SheetNameRelation;

/**
 * The same person twice. In the order of the file the first row counts; a later one is a repeat only when nothing
 * says it may be somebody else, otherwise the user is asked. One instance per run: it remembers the rows it saw.
 */
final class SheetDuplicateResolver
{
    /** How many unfound rows with one ID are remembered: a filler ID may stand beside many names. */
    private const UNFOUND_PER_ID = 10;

    /** @var array<string, SheetDraftEntity> a ref => the row that counts it */
    private array $claimed = [];

    /** @var array<array-key, list<SheetDraftEntity>> an ID => the first unfound rows with it */
    private array $unfoundIds = [];

    /** @var array<array-key, list<SheetDraftEntity>> a name without spaces => the unfound rows with it */
    private array $unfoundNames = [];

    public function __construct(
        private readonly SheetCandidateMatcher $candidates,
        private readonly SheetGuardResolver $guard,
    ) {}

    /** Turns a second row tied to a counted person into a question when the two rows may not be one person. */
    public function question(SheetDraftEntity $draft, SheetPeople $people): void
    {
        $person = $draft->person;
        $first = $person === null ? null : ($this->claimed[$person->ref] ?? null);
        if ($person === null || $first === null || $this->sameAgain($first, $draft)) {
            return;
        }

        $matches = [$person->ref => new SheetMatchEntity($person, $this->relationOf($draft, $people->get($person->ref)))];
        foreach ($draft->candidates as $candidate) {
            $matches[$candidate['entity']->ref] ??= new SheetMatchEntity($candidate['entity'], $candidate['relation']);
        }

        $more = $draft->moreCandidates;
        $draft->reopen();
        $draft->review(SheetCheckNote::SamePersonTwice, 'في السطر '.$first->row->row);
        $this->guard->offer($draft, $matches, $more);
    }

    /** Counts the row, or marks it as a repeat of an earlier one. */
    public function claim(SheetDraftEntity $draft): void
    {
        $person = $draft->person;
        if ($person !== null) {
            $first = $this->claimed[$person->ref] ??= $draft;
            if ($first !== $draft && ($draft->matchedBy === SheetRowResult::BY_CHOICE || $this->sameAgain($first, $draft))) {
                $this->repeat($draft, $first);
            }
        } elseif ($draft->status === SheetCheckStatus::NotFound) {
            $this->claimUnfound($draft);
        }
    }

    public function label(SheetDraftEntity $draft): void
    {
        if ($draft->duplicateOf !== null) {
            $draft->note(SheetCheckNote::Duplicate, 'مكرر مع السطر '.$draft->duplicateOf);
        } elseif ($draft->duplicateRows !== []) {
            $draft->note(SheetCheckNote::Duplicate, 'تكرر أيضًا في السطر '.implode('، ', $draft->duplicateRows));
        }
    }

    private function claimUnfound(SheetDraftEntity $draft): void
    {
        $row = $draft->row;
        $first = $this->sameUnfound($row);
        if ($first !== null) {
            $this->repeat($draft, $first);

            return;
        }

        if ($row->id !== null && count($this->unfoundIds[$row->id] ?? []) < self::UNFOUND_PER_ID) {
            $this->unfoundIds[$row->id][] = $draft;
        }

        if ($row->key !== '') {
            $this->unfoundNames[SheetNameMatcher::solid($row->key)][] = $draft;
        }
    }

    /** An earlier row of the same unknown person: one ID beside two different names is two people. */
    private function sameUnfound(SheetRow $row): ?SheetDraftEntity
    {
        foreach ($row->id === null ? [] : ($this->unfoundIds[$row->id] ?? []) as $earlier) {
            if ($row->key === '' || $this->candidates->sameName($row->key, $earlier->row->key)) {
                return $earlier;
            }
        }

        foreach ($this->unfoundNames[SheetNameMatcher::solid($row->key)] ?? [] as $earlier) {
            if ($this->sameWriting($earlier->row, $row)) {
                return $earlier;
            }
        }

        return null;
    }

    private function repeat(SheetDraftEntity $later, SheetDraftEntity $first): void
    {
        $later->duplicateOf = $first->row->row;
        $first->duplicateRows[] = $later->row->row;
    }

    /** An ID beside a name that is not its holder's may be a relative's, so there it proves nothing about the other row. */
    private function sameAgain(SheetDraftEntity $first, SheetDraftEntity $later): bool
    {
        $byOneId = $first->matchedBy === SheetRowResult::BY_ID
            && $later->matchedBy === SheetRowResult::BY_ID
            && $first->row->id === $later->row->id
            && ! $first->has(SheetCheckNote::NameDiffers)
            && ! $later->has(SheetCheckNote::NameDiffers);

        return $byOneId || $this->sameWriting($first->row, $later->row);
    }

    /** The same name, and neither the IDs nor the governorates contradict; a missing one contradicts nothing. */
    private function sameWriting(SheetRow $first, SheetRow $later): bool
    {
        return $first->key !== ''
            && SheetNameMatcher::solid($first->key) === SheetNameMatcher::solid($later->key)
            && ($first->id === null || $later->id === null || $first->id === $later->id)
            && ($first->governorateId === null || $later->governorateId === null || $first->governorateId === $later->governorateId);
    }

    private function relationOf(SheetDraftEntity $draft, SheetKnownEntity $known): SheetNameRelation
    {
        if ($draft->matchedBy === SheetRowResult::BY_ID) {
            return SheetNameRelation::IdHolder;
        }

        return $this->candidates->closest($draft->row->key, $known) ?? SheetNameRelation::Similar;
    }
}
