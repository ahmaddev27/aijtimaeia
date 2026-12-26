<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckReason;
use App\Support\NationalId;

/** A row without a usable ID, or with one nobody holds: the name decides, or asks. */
final class SheetNameResolver
{
    public function __construct(
        private readonly SheetCandidateMatcher $candidates,
        private readonly SheetGuardResolver $guard,
        private readonly SheetNameMatcher $names,
    ) {}

    public function resolve(SheetDraftEntity $draft, SheetPeople $people): void
    {
        $this->noteId($draft);
        $key = $draft->row->key;
        $matches = $this->candidates->matches($draft->row, $key, $people);
        $holders = array_filter($matches, fn (SheetMatchEntity $match): bool => $match->exact() && $match->entity->offerable)
            ?: $this->shortened($draft->row, $matches, $people);

        if ($holders === []) {
            $this->near($draft, $matches, $people->more($key));
        } elseif (count($holders) === 1) {
            $this->single($draft, $holders, $matches, $people);
        } else {
            $this->several($draft, $holders, $matches, $people);
        }
    }

    /**
     * The one person whose own name this can be, when the row or the registry only leaves names out of the middle of it.
     * Everything else in the row must be silent: an ID text or another governorate speaks for somebody else.
     *
     * @param  array<string, SheetMatchEntity>  $matches
     * @return array<string, SheetMatchEntity> one person or nobody
     */
    private function shortened(SheetRow $row, array $matches, SheetPeople $people): array
    {
        $own = array_filter($matches, fn (SheetMatchEntity $match): bool => $this->candidates->ownName($row->key, $people->get($match->entity->ref)));
        if (count($own) !== 1 || $row->idState !== SheetRow::ID_NONE) {
            return [];
        }

        $person = array_values($own)[0]->entity;
        $elsewhere = $row->governorateId !== null && $person->governorateId !== null && $row->governorateId !== $person->governorateId;
        $shortens = array_any($people->get($person->ref)->names, fn (string $name): bool => $this->names->shortens($row->key, $name));

        return $person->offerable && ! $elsewhere && $shortens ? $own : [];
    }

    private function noteId(SheetDraftEntity $draft): void
    {
        $state = $draft->row->idState;
        if ($state === SheetRow::ID_BAD_CHECK || $state === SheetRow::ID_UNUSABLE) {
            $draft->note(SheetCheckNote::IdInvalid);
        } elseif ($draft->row->id !== null) {
            $draft->note(SheetCheckNote::IdUnknown);
        }
    }

    /**
     * @param  array<string, SheetMatchEntity>  $holder  exactly one
     * @param  array<string, SheetMatchEntity>  $matches
     */
    private function single(SheetDraftEntity $draft, array $holder, array $matches, SheetPeople $people): void
    {
        if ($this->hiddenNamesake($matches)) {
            $draft->hidden = true;
            $this->guard->offer($draft, $holder);

            return;
        }

        $person = array_values($holder)[0]->entity;
        $current = $people->get($person->ref)->current();
        if (SheetNameMatcher::solid($current) !== SheetNameMatcher::solid($draft->row->key)) {
            $draft->note(SheetCheckNote::OtherSpelling, 'الاسم في السجل: '.$person->name);
        }

        $this->tie($draft, $holder, $matches, $people);
    }

    /**
     * @param  array<string, SheetMatchEntity>  $holder  exactly one
     * @param  array<string, SheetMatchEntity>  $matches
     */
    private function tie(SheetDraftEntity $draft, array $holder, array $matches, SheetPeople $people): void
    {
        $person = array_values($holder)[0]->entity;
        if ($person->received() && $this->hasAnotherId($person, $draft->row, $people)) {
            $draft->review(SheetCheckNote::RecipientSimilar);
            $this->guard->offer($draft, $holder);

            return;
        }

        if (! $person->paid() && $this->guard->ask($draft, $holder, $matches)) {
            return;
        }

        $draft->tie($person, SheetRowResult::BY_NAME);
    }

    /** Two sound IDs that differ are two people with one name, unless he was paid under the ID of the row. */
    private function hasAnotherId(SheetEntity $person, SheetRow $row, SheetPeople $people): bool
    {
        return in_array($row->idState, [SheetRow::ID_VALID, SheetRow::ID_PADDED], true)
            && $person->nationalId !== $row->id
            && NationalId::hasValidChecksum((string) $person->nationalId)
            && ! array_any($people->frozenHolders((string) $row->id), fn (SheetKnownEntity $known): bool => $known->entity->ref === $person->ref);
    }

    /**
     * Somebody this user may not see was paid under exactly this name.
     *
     * @param  array<string, SheetMatchEntity>  $matches
     */
    private function hiddenNamesake(array $matches): bool
    {
        return $this->guard->anyHidden(array_filter($matches, fn (SheetMatchEntity $match): bool => $match->exact()));
    }

    /**
     * Several people carry the name: the governorate may tell them apart, unless one outside it was paid.
     *
     * @param  array<string, SheetMatchEntity>  $holders
     * @param  array<string, SheetMatchEntity>  $matches
     */
    private function several(SheetDraftEntity $draft, array $holders, array $matches, SheetPeople $people): void
    {
        $governorate = $draft->row->governorateId;
        $there = array_filter($holders, fn (SheetMatchEntity $match): bool => $governorate !== null && $match->entity->governorateId === $governorate);
        $paid = array_filter($holders, fn (SheetMatchEntity $match): bool => $match->entity->paid());
        $draft->hidden = $this->hiddenNamesake($matches);

        if (count($there) === 1 && ! $draft->hidden && array_diff_key($paid, $there) === []) {
            $this->tie($draft, $there, $matches, $people);
            if ($draft->person !== null) {
                $draft->note(SheetCheckNote::GovernorateUsed);
            }

            return;
        }

        $this->undecided($draft, $holders, $matches, $paid !== []);
    }

    /**
     * @param  array<string, SheetMatchEntity>  $holders
     * @param  array<string, SheetMatchEntity>  $matches
     */
    private function undecided(SheetDraftEntity $draft, array $holders, array $matches, bool $somebodyPaid): void
    {
        if ($somebodyPaid) {
            $draft->review(SheetCheckNote::SameNameSeveral);
            $this->guard->offer($draft, $holders);

            return;
        }

        if ($this->guard->ask($draft, $holders, $matches)) {
            return;
        }

        $draft->notReceived($this->bestReason($holders));
        if (! $draft->hidden) {
            $draft->note(SheetCheckNote::SameNameNone);
        }

        $this->guard->offer($draft, $holders);
    }

    /** @param  array<string, SheetMatchEntity>  $holders */
    private function bestReason(array $holders): SheetCheckReason
    {
        $reasons = array_map(fn (SheetMatchEntity $match): SheetCheckReason => $match->entity->reason(), array_values($holders));

        foreach (SheetCheckReason::cases() as $reason) {
            if (in_array($reason, $reasons, true)) {
                return $reason;
            }
        }

        return SheetCheckReason::NoStudy;
    }

    /**
     * Nobody has exactly this name.
     *
     * @param  array<string, SheetMatchEntity>  $matches
     */
    private function near(SheetDraftEntity $draft, array $matches, int $more): void
    {
        $draft->hidden = $draft->hidden || $this->guard->anyHidden($matches);
        $shown = array_filter($matches, fn (SheetMatchEntity $match): bool => $match->entity->offerable);
        $near = array_filter($shown, fn (SheetMatchEntity $match): bool => ! $match->similar());

        if (array_filter($shown, fn (SheetMatchEntity $match): bool => $match->entity->paid()) !== []) {
            $paidNear = array_filter($near, fn (SheetMatchEntity $match): bool => $match->entity->paid());
            $draft->review($paidNear !== [] ? SheetCheckNote::NearNames : SheetCheckNote::RecipientSimilar);
        } elseif ($near !== []) {
            $draft->notReceived(SheetCheckReason::NearOnly);
        } else {
            $this->nobody($draft);
        }

        $this->guard->offer($draft, $shown, $more);
    }

    /** A valid ID that nobody holds is an answer without a name too. */
    private function nobody(SheetDraftEntity $draft): void
    {
        $words = count($this->names->words($draft->row->key));
        if ($words >= 2 || ($words === 0 && $draft->has(SheetCheckNote::IdUnknown))) {
            $draft->notFound();

            return;
        }

        $draft->review($words === 1 ? SheetCheckNote::IncompleteName : SheetCheckNote::NoIdentity);
    }
}
