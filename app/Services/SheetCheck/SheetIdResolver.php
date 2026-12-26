<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;
use App\Enums\SheetNameRelation;

/** A row whose ID somebody holds. */
final class SheetIdResolver
{
    public function __construct(
        private readonly SheetCandidateMatcher $candidates,
        private readonly SheetGuardResolver $guard,
    ) {}

    /** @param  non-empty-list<SheetKnownEntity>  $holders */
    public function resolve(SheetDraftEntity $draft, array $holders, SheetPeople $people): void
    {
        $visible = array_values(array_filter($holders, fn (SheetKnownEntity $holder): bool => $holder->entity->offerable));

        if (count($visible) < count($holders)) {
            // The same answer whatever the name is: another one would tell who holds the ID.
            $draft->hidden = true;
            $this->offer($draft, $visible, $this->candidates->matches($draft->row, $draft->row->key, $people), $people);
        } elseif (count($holders) > 1) {
            $this->conflict($draft, $holders, [], $people);
        } else {
            $this->single($draft, $holders[0], $people);
        }
    }

    private function single(SheetDraftEntity $draft, SheetKnownEntity $holder, SheetPeople $people): void
    {
        $key = $draft->row->key;
        $ownName = $key === '' || $this->candidates->ownName($key, $holder);
        $sameLetters = $key === '' || $this->candidates->ownLetters($key, $holder);
        $byName = $sameLetters ? [] : $this->candidates->matches($draft->row, $key, $people);
        if ($this->contradicts($key, $holder, $ownName, $byName, $people)) {
            $this->conflict($draft, [$holder], $byName, $people);

            return;
        }

        if (! $ownName) {
            $draft->note(SheetCheckNote::NameDiffers, 'الاسم في السجل: '.$holder->entity->name);
        }

        if (! $holder->entity->paid() && $this->paidElsewhere($draft, $holder, $people)) {
            return;
        }

        $draft->tie($holder->entity, SheetRowResult::BY_ID);
    }

    /**
     * The name has nothing to do with the holder, or it is somebody else's own: the ID may be a relative's. A holder
     * whose own name it is, but for a letter, gives way only to somebody who has it letter by letter.
     *
     * @param  bool  $ownName  the row's name reads as the holder's own
     * @param  array<string, SheetMatchEntity>  $byName  who the name leads to
     */
    private function contradicts(string $key, SheetKnownEntity $holder, bool $ownName, array $byName, SheetPeople $people): bool
    {
        unset($byName[$holder->entity->ref]);
        $namesakes = array_filter(
            $byName,
            fn (SheetMatchEntity $match): bool => ($match->entity->offerable || $match->entity->paid())
                && ($ownName ? $match->exact() : $this->candidates->ownName($key, $people->get($match->entity->ref))),
        );

        return $namesakes !== [] || (! $ownName && $this->candidates->closest($key, $holder) === null);
    }

    /** Somebody else was paid under this very name, or with this ID on the record. */
    private function paidElsewhere(SheetDraftEntity $draft, SheetKnownEntity $holder, SheetPeople $people): bool
    {
        $probe = $draft->row->key !== '' ? $draft->row->key : $holder->current();
        $others = [];
        foreach ($people->related($probe) as $known) {
            $relation = $this->candidates->closest($probe, $known);
            if (in_array($relation, [SheetNameRelation::Exact, SheetNameRelation::SameWords], true)) {
                $others[$known->entity->ref] = new SheetMatchEntity($known->entity, $relation);
            }
        }

        foreach ($people->frozenHolders((string) $draft->row->id) as $known) {
            $others[$known->entity->ref] ??= new SheetMatchEntity($known->entity, SheetNameRelation::OldId);
        }

        $tied = [$holder->entity->ref => new SheetMatchEntity($holder->entity, SheetNameRelation::IdHolder)];

        return $this->guard->ask($draft, $tied, $others);
    }

    /**
     * The ID says one person and the name another, or two people hold the ID.
     *
     * @param  list<SheetKnownEntity>  $holders
     * @param  array<string, SheetMatchEntity>  $byName  who the name leads to
     */
    private function conflict(SheetDraftEntity $draft, array $holders, array $byName, SheetPeople $people): void
    {
        $draft->hidden = $this->guard->anyHidden($byName);
        $draft->review(SheetCheckNote::IdNameConflict);
        $this->offer($draft, $holders, $byName, $people);
    }

    /**
     * @param  list<SheetKnownEntity>  $holders
     * @param  array<string, SheetMatchEntity>  $byName  who the name leads to
     */
    private function offer(SheetDraftEntity $draft, array $holders, array $byName, SheetPeople $people): void
    {
        $more = $byName === [] ? 0 : $people->more($draft->row->key);
        foreach ($holders as $holder) {
            $ref = $holder->entity->ref;
            $more -= (int) ($more > 0 && ! isset($byName[$ref]) && $this->countedAsMore($draft->row->key, $holder));
            $byName[$ref] = new SheetMatchEntity($holder->entity, SheetNameRelation::IdHolder);
        }

        $this->guard->offer($draft, $byName, $more);
    }

    /** Whether the finder left this holder out as one near person too many. */
    private function countedAsMore(string $key, SheetKnownEntity $holder): bool
    {
        $person = $holder->entity;

        return $person->personId !== null && ! $person->deleted && ! $person->paid()
            && $this->candidates->closest($key, $holder) !== null;
    }
}
