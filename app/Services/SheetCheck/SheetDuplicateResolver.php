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

    /** @var array<string, SheetCountedRow> a ref => the row that counts it */
    private array $claimed = [];

    /** @var array<array-key, array<int, SheetCountedRow>> an ID => the first unfound rows with it, by row number */
    private array $unfoundIds = [];

    /** @var array<array-key, array<int, SheetCountedRow>> a name without spaces => the unfound rows with it, by row number */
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
        if ($person === null || $first === null || $first->isRepeatedBy($draft)) {
            return;
        }

        $matches = [$person->ref => new SheetMatchEntity($person, $this->relationOf($draft, $people->get($person->ref)))];
        foreach ($draft->candidates as $candidate) {
            $matches[$candidate['entity']->ref] ??= new SheetMatchEntity($candidate['entity'], $candidate['relation']);
        }

        $more = $draft->moreCandidates;
        $draft->reopen();
        $draft->review(SheetCheckNote::SamePersonTwice, 'في السطر '.$first->number());
        $this->guard->offer($draft, $matches, $more);
    }

    /** Counts the row, or marks it as a repeat of an earlier one: a doubtful one was turned into a question before. */
    public function claim(SheetDraftEntity $draft): void
    {
        $ref = $draft->person?->ref;
        if ($ref === null) {
            $this->claimUnfound($draft);
        } elseif (isset($this->claimed[$ref])) {
            $this->claimed[$ref]->repeat($draft);
        } else {
            $this->claimed[$ref] = new SheetCountedRow($draft);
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

    /** A row that was answered without a person. */
    private function claimUnfound(SheetDraftEntity $draft): void
    {
        if ($draft->status === SheetCheckStatus::Review) {
            return;
        }

        $first = $this->sameUnfound($draft);
        if ($first === null) {
            $first = new SheetCountedRow($draft);
        } else {
            $first->repeat($draft);
        }

        $this->remember($first, $draft);
    }

    private function remember(SheetCountedRow $first, SheetDraftEntity $draft): void
    {
        $row = $draft->row;
        if ($row->id !== null && count($this->unfoundIds[$row->id] ?? []) < self::UNFOUND_PER_ID) {
            $this->unfoundIds[$row->id][$first->number()] = $first;
        }

        if ($row->key !== '' && ! $draft->has(SheetCheckNote::SameNameNone)) {
            $this->unfoundNames[SheetNameMatcher::solid($row->key)][$first->number()] = $first;
        }
    }

    /** An earlier row of the same unknown person. Of a name that several people carry, only one ID can tell. */
    private function sameUnfound(SheetDraftEntity $draft): ?SheetCountedRow
    {
        $row = $draft->row;
        $byId = $row->id === null ? [] : ($this->unfoundIds[$row->id] ?? []);
        $byName = $draft->has(SheetCheckNote::SameNameNone) ? [] : ($this->unfoundNames[SheetNameMatcher::solid($row->key)] ?? []);

        return array_find($byId, fn (SheetCountedRow $earlier): bool => $this->isOneName($row->key, $earlier))
            ?? array_find($byName, fn (SheetCountedRow $earlier): bool => $earlier->isWrittenLike($row));
    }

    /** One ID beside two different names is two people, so the name must fit every name met with it. */
    private function isOneName(string $key, SheetCountedRow $earlier): bool
    {
        return $key === '' || array_all($earlier->names(), fn (string $name): bool => $this->candidates->sameName($key, $name));
    }

    private function relationOf(SheetDraftEntity $draft, SheetKnownEntity $known): SheetNameRelation
    {
        if ($draft->matchedBy === SheetRowResult::BY_ID) {
            return SheetNameRelation::IdHolder;
        }

        return $this->candidates->closest($draft->row->key, $known) ?? SheetNameRelation::Similar;
    }
}
