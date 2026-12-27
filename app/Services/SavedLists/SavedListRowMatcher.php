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
 * Decides one row on its own: tied to a person of the registry, or left for the user. The rules are tried in their
 * order and the first that applies wins. A person known only from humanitarian cases is never tied, and the reason
 * given never says that they exist.
 */
final class SavedListRowMatcher
{
    /** A name alone ties a row only when it has this many words. */
    private const FULL_NAME_WORDS = 3;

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

        return $this->byId($row, $people)
            ?? $this->byName($row, $people, array_values(array_filter($exact, $this->registry(...))), $phones)
            ?? $this->wait($row, $this->doubt($row, $people, $exact, $deletedKeys));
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

    /** A sound ID that somebody holds, or was paid under, settles the row one way or the other. */
    private function byId(SheetRow $row, SheetPeople $people): ?SavedListVerdict
    {
        $id = $this->rules->soundId($row);
        $holders = $id === null ? [] : $people->holders($id);
        if ($id === null || ($holders === [] && $people->frozenHolders($id) === [])) {
            return null;
        }

        $living = array_values(array_filter($holders, fn (SheetKnownEntity $holder): bool => $this->registry($holder) && ! $holder->entity->deleted));

        return match (count($living)) {
            0 => $this->wait($row, $this->nobodyToTie($holders)),
            1 => $this->rules->fits($row, $living[0])
                ? $this->link($row, $living[0], SavedListLinkSource::Id)
                : $this->wait($row, SavedListWaitReason::IdOtherName),
            default => $this->wait($row, SavedListWaitReason::IdShared),
        };
    }

    /** @param  list<SheetKnownEntity>  $holders  none of them a living person of the registry */
    private function nobodyToTie(array $holders): SavedListWaitReason
    {
        return match (true) {
            array_any($holders, $this->registry(...)) => SavedListWaitReason::IdDeleted,
            $holders !== [] => SavedListWaitReason::NeedsCheck,
            default => SavedListWaitReason::IdOtherName,
        };
    }

    /**
     * The one person with exactly this full name; among namesakes, the one who also has the phone of the row.
     *
     * @param  list<SheetKnownEntity>  $namesakes  the living people of the registry with exactly this name
     * @param  array<int, list<string>>  $phones
     */
    private function byName(SheetRow $row, SheetPeople $people, array $namesakes, array $phones): ?SavedListVerdict
    {
        if ($namesakes === [] || count($this->names->words($row->key)) < self::FULL_NAME_WORDS) {
            return null;
        }
        if (count($namesakes) === 1) {
            return $this->contradicts($row, $people, $namesakes[0])
                ? null
                : $this->link($row, $namesakes[0], SavedListLinkSource::Name);
        }

        $mine = PhoneNormalizer::extract($row->phoneText);
        $sharing = array_values(array_filter($namesakes, fn (SheetKnownEntity $known): bool => array_intersect($mine, $phones[$known->entity->personId] ?? []) !== []));

        return count($sharing) === 1 && ! $this->contradicts($row, $people, $sharing[0])
            ? $this->link($row, $sharing[0], SavedListLinkSource::Phone)
            : $this->wait($row, SavedListWaitReason::Namesake);
    }

    /** Two sound IDs that differ, or the ID of the row in somebody else's hands. */
    private function contradicts(SheetRow $row, SheetPeople $people, SheetKnownEntity $person): bool
    {
        $holders = $row->id === null ? [] : [...$people->holders($row->id), ...$people->frozenHolders($row->id)];

        return $this->rules->idsDiffer($this->rules->soundId($row), $this->rules->soundPersonId($person))
            || ! array_all($holders, fn (SheetKnownEntity $holder): bool => $holder->entity->ref === $person->entity->ref);
    }

    /**
     * Why a row that nothing ties waits. «Not in the structure» is said only when nothing speaks against it.
     *
     * @param  list<SheetKnownEntity>  $exact
     * @param  array<string, true>  $deletedKeys
     */
    private function doubt(SheetRow $row, SheetPeople $people, array $exact, array $deletedKeys): SavedListWaitReason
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
            count($this->names->words($row->key)) < self::FULL_NAME_WORDS => SavedListWaitReason::ShortName,
            $people->more($row->key) > 0 => SavedListWaitReason::PossibleSame,
            default => SavedListWaitReason::NotInStructure,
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
