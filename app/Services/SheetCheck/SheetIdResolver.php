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
        if (count($holders) > 1) {
            $this->conflict($draft, $holders, [], 0);

            return;
        }

        $holder = $holders[0];
        $key = $draft->row->key;
        $ownName = $key === '' || $this->candidates->ownName($key, $holder);
        $byName = $ownName ? [] : $this->candidates->matches($draft->row, $key, $people);
        if (! $ownName && $this->contradicts($key, $holder, $byName, $people)) {
            $this->conflict($draft, $holders, $byName, $people->more($key));

            return;
        }

        if (! $holder->entity->offerable) {
            $draft->hidden = true;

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
     * The name has nothing to do with the holder, or it is somebody else's own: the ID may be a relative's.
     *
     * @param  array<string, SheetMatchEntity>  $byName  who the name leads to
     */
    private function contradicts(string $key, SheetKnownEntity $holder, array $byName, SheetPeople $people): bool
    {
        unset($byName[$holder->entity->ref]);
        $namesakes = array_filter(
            $byName,
            fn (SheetMatchEntity $match): bool => ($match->entity->offerable || $match->entity->paid())
                && $this->candidates->ownName($key, $people->get($match->entity->ref)),
        );

        return $namesakes !== [] || $this->candidates->closest($key, $holder) === null;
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
     * @param  int  $more  near people the name leads to that were not kept
     */
    private function conflict(SheetDraftEntity $draft, array $holders, array $byName, int $more): void
    {
        foreach ($holders as $holder) {
            $byName[$holder->entity->ref] = new SheetMatchEntity($holder->entity, SheetNameRelation::IdHolder);
        }

        $draft->hidden = $this->guard->anyHidden($byName);
        $draft->review(SheetCheckNote::IdNameConflict);
        $this->guard->offer($draft, $byName, $more);
    }
}
