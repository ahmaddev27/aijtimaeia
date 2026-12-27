<?php

namespace App\Services\SavedLists;

use App\Enums\SavedListLinkSource;
use App\Enums\SavedListWaitReason;
use App\Services\SheetCheck\SheetKnownEntity;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Services\SheetCheck\SheetPeople;
use App\Services\SheetCheck\SheetRow;
use App\Support\PhoneNormalizer;

/**
 * Decides one row on its own: tied to a person of the registry, added as a new one, or left for the user. The rules
 * are tried in their order and the first that applies wins. A person known only from humanitarian cases is never tied,
 * and the reason given never says that they exist.
 */
final class SavedListRowMatcher
{
    public function __construct(
        private readonly SavedListNameRules $rules,
        private readonly SheetNameMatcher $names,
    ) {}

    /**
     * @param  array<int, list<string>>  $phones  person id => stored phones
     * @param  array<string, true>  $deletedKeys  the names a deleted person has
     */
    public function match(SheetRow $row, SheetPeople $people, array $phones, array $deletedKeys): SavedListVerdict
    {
        $unreadable = $this->nameProblem($row);
        if ($unreadable !== null) {
            return $this->wait($row, $unreadable);
        }

        $exact = $this->rules->exactLiving($row->key, $people);

        return $this->byId($row, $people, $exact, $phones)
            ?? $this->byPhone($row, $people, $exact, $phones)
            ?? $this->newOrWait($row, $people, $exact, $deletedKeys);
    }

    private function nameProblem(SheetRow $row): ?SavedListWaitReason
    {
        return match (true) {
            $row->key === '' => SavedListWaitReason::NoName,
            mb_strlen((string) $row->name) > SavedListPlan::LENGTHS['name']
                || mb_strlen($row->key) > SavedListPlan::LENGTHS['search_name'] => SavedListWaitReason::NameCut,
            default => null,
        };
    }

    /**
     * A sound ID that somebody holds, or was paid under, settles the row one way or the other.
     *
     * @param  list<SheetKnownEntity>  $exact
     * @param  array<int, list<string>>  $phones
     */
    private function byId(SheetRow $row, SheetPeople $people, array $exact, array $phones): ?SavedListVerdict
    {
        $id = $this->rules->soundId($row);
        $holders = $id === null ? [] : $people->holders($id);
        if ($id === null || ($holders === [] && $people->frozenHolders($id) === [])) {
            return null;
        }

        $living = array_values(array_filter($holders, fn (SheetKnownEntity $holder): bool => $this->registry($holder) && ! $holder->entity->deleted));

        return match (count($living)) {
            0 => $this->wait($row, $this->nobodyToTie($holders)),
            1 => $this->tieHolder($row, $living[0], $exact, $phones),
            default => $this->wait($row, SavedListWaitReason::IdShared),
        };
    }

    /** @param  list<SheetKnownEntity>  $holders  none of them a living person of the registry */
    private function nobodyToTie(array $holders): SavedListWaitReason
    {
        return match (true) {
            array_any($holders, fn (SheetKnownEntity $holder): bool => $this->registry($holder)) => SavedListWaitReason::IdDeleted,
            $holders !== [] => SavedListWaitReason::NeedsCheck,
            default => SavedListWaitReason::IdOtherName,
        };
    }

    /**
     * @param  list<SheetKnownEntity>  $exact
     * @param  array<int, list<string>>  $phones
     */
    private function tieHolder(SheetRow $row, SheetKnownEntity $holder, array $exact, array $phones): SavedListVerdict
    {
        if (! $this->rules->fits($row, $holder)) {
            return $this->wait($row, SavedListWaitReason::IdOtherName);
        }

        return $this->noOtherNamesake($row, $holder, $exact, $phones)
            ? $this->link($row, $holder, SavedListLinkSource::Id)
            : $this->wait($row, SavedListWaitReason::Namesake);
    }

    /**
     * Others with exactly this name are no doubt only when the holder has it too and nothing speaks against them.
     *
     * @param  list<SheetKnownEntity>  $exact
     * @param  array<int, list<string>>  $phones
     */
    private function noOtherNamesake(SheetRow $row, SheetKnownEntity $holder, array $exact, array $phones): bool
    {
        $others = array_filter($exact, fn (SheetKnownEntity $known): bool => $known->entity->ref !== $holder->entity->ref);
        if ($others === []) {
            return true;
        }

        return count($others) < count($exact)
            && ! $this->governorateDisagrees($row, $holder)
            && ! $this->phoneDisagrees($row, $holder, $phones);
    }

    private function governorateDisagrees(SheetRow $row, SheetKnownEntity $known): bool
    {
        $theirs = $known->entity->governorateId;

        return $row->governorateId !== null && $theirs !== null && $row->governorateId !== $theirs;
    }

    /** @param  array<int, list<string>>  $phones */
    private function phoneDisagrees(SheetRow $row, SheetKnownEntity $known, array $phones): bool
    {
        $mine = PhoneNormalizer::extract($row->phoneText);
        $theirs = $phones[$known->entity->personId] ?? [];

        return $mine !== [] && $theirs !== [] && array_intersect($mine, $theirs) === [];
    }

    /**
     * The only person with this full name, who also has the phone of the row.
     *
     * @param  list<SheetKnownEntity>  $exact
     * @param  array<int, list<string>>  $phones
     */
    private function byPhone(SheetRow $row, SheetPeople $people, array $exact, array $phones): ?SavedListVerdict
    {
        if (count($this->names->words($row->key)) < 3 || count($exact) !== 1 || ! $this->registry($exact[0])) {
            return null;
        }

        $person = $exact[0];
        $contradicted = ! $this->nobodyElseHolds($row, $people, $person)
            || $this->rules->idsDiffer($this->rules->soundId($row), $this->rules->soundPersonId($person));
        $shared = array_intersect(PhoneNormalizer::extract($row->phoneText), $phones[$person->entity->personId] ?? []);

        return $contradicted || $shared === [] ? null : $this->link($row, $person, SavedListLinkSource::Phone);
    }

    private function nobodyElseHolds(SheetRow $row, SheetPeople $people, SheetKnownEntity $person): bool
    {
        $holders = $row->id === null ? [] : [...$people->holders($row->id), ...$people->frozenHolders($row->id)];

        return array_all($holders, fn (SheetKnownEntity $holder): bool => $holder->entity->ref === $person->entity->ref);
    }

    /**
     * @param  list<SheetKnownEntity>  $exact
     * @param  array<string, true>  $deletedKeys
     */
    private function newOrWait(SheetRow $row, SheetPeople $people, array $exact, array $deletedKeys): SavedListVerdict
    {
        $reason = $this->doubt($row, $people, $exact, $deletedKeys);

        return $reason === null ? new SavedListVerdict($row, SavedListVerdict::ADD) : $this->wait($row, $reason);
    }

    /**
     * @param  list<SheetKnownEntity>  $exact
     * @param  array<string, true>  $deletedKeys
     */
    private function doubt(SheetRow $row, SheetPeople $people, array $exact, array $deletedKeys): ?SavedListWaitReason
    {
        if (in_array($row->idState, [SheetRow::ID_BAD_CHECK, SheetRow::ID_UNUSABLE], true)) {
            return SavedListWaitReason::BadId;
        }

        $blockers = $this->rules->blockers($row, $people);
        if ($blockers !== []) {
            return $this->blockedBy($blockers, $exact);
        }

        return match (true) {
            $this->rules->namesNobody($row) => SavedListWaitReason::NeedsCheck,
            isset($deletedKeys[$row->key]) => SavedListWaitReason::DeletedSameName,
            count($this->names->words($row->key)) < 3 => SavedListWaitReason::ShortName,
            $people->more($row->key) > 0 => SavedListWaitReason::PossibleSame,
            default => null,
        };
    }

    /**
     * @param  non-empty-list<SheetKnownEntity>  $blockers
     * @param  list<SheetKnownEntity>  $exact
     */
    private function blockedBy(array $blockers, array $exact): SavedListWaitReason
    {
        return match (true) {
            ! array_any($blockers, fn (SheetKnownEntity $known): bool => $this->registry($known)) => SavedListWaitReason::NeedsCheck,
            count($exact) > 1 => SavedListWaitReason::Namesake,
            default => SavedListWaitReason::PossibleSame,
        };
    }

    private function registry(SheetKnownEntity $known): bool
    {
        return str_starts_with($known->entity->ref, 'p:');
    }

    private function link(SheetRow $row, SheetKnownEntity $known, SavedListLinkSource $source): SavedListVerdict
    {
        return new SavedListVerdict($row, SavedListVerdict::LINK, personId: $known->entity->personId, source: $source);
    }

    private function wait(SheetRow $row, SavedListWaitReason $reason): SavedListVerdict
    {
        return new SavedListVerdict($row, SavedListVerdict::WAIT, reason: $reason);
    }
}
