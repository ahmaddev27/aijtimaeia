<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetNameRelation;

/** How the people the finder proposed stand to one row, and which of them are offered to the user. */
final class SheetCandidateMatcher
{
    /** How many people who were not paid are offered for one row. */
    public const UNPAID_LIMIT = 10;

    public function __construct(private readonly SheetNameMatcher $names) {}

    /** The closest relation of a name to anything this person was ever called. */
    public function closest(string $key, SheetKnownEntity $known): ?SheetNameRelation
    {
        return $this->names->closest($key, ...$known->allNames());
    }

    /** Whether the name of a row reads as this person's own. */
    public function ownName(string $key, SheetKnownEntity $known): bool
    {
        foreach ($known->allNames() as $name) {
            if ($this->sameName($key, $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether two names read as one person's: equal, or a slip or a shorter form with the same first word. Another first
     * word may mean a brother or the father, and only the outer words in common a cousin.
     */
    public function sameName(string $key, string $name): bool
    {
        return match ($this->names->relation($key, $name)) {
            SheetNameRelation::Exact, SheetNameRelation::SameWords => true,
            SheetNameRelation::Spelling, SheetNameRelation::Contained => $this->firstWord($key) === $this->firstWord($name),
            default => false,
        };
    }

    /**
     * Everybody the name, or the ID of a paid record, leads to; also those who may not be shown.
     *
     * @return array<string, SheetMatchEntity> by ref
     */
    public function matches(SheetRow $row, string $key, SheetPeople $people): array
    {
        $matches = [];
        foreach ($people->related($key) as $known) {
            $match = $this->match($key, $known);
            if ($match !== null) {
                $matches[$known->entity->ref] = $match;
            }
        }

        foreach ($row->id === null ? [] : $people->frozenHolders($row->id) as $known) {
            $matches[$known->entity->ref] ??= new SheetMatchEntity($known->entity, SheetNameRelation::OldId);
        }

        return $matches;
    }

    /**
     * Paid first, then the closest, then the row's governorate. Every paid person is kept.
     *
     * @param  array<array-key, SheetMatchEntity>  $matches
     * @return array{list<array{entity: SheetEntity, relation: SheetNameRelation}>, int} the offered ones, and how many were left out
     */
    public function offered(array $matches, ?int $governorateId): array
    {
        $shown = array_values(array_filter($matches, fn (SheetMatchEntity $match): bool => $match->entity->offerable));
        $order = fn (SheetMatchEntity $match): array => [
            (int) ! $match->entity->paid(),
            $match->relation->rank(),
            (int) ($governorateId === null || $match->entity->governorateId !== $governorateId),
        ];
        usort($shown, fn (SheetMatchEntity $a, SheetMatchEntity $b): int => ($order($a) <=> $order($b)) ?: strnatcmp($a->entity->ref, $b->entity->ref));

        $paid = count(array_filter($shown, fn (SheetMatchEntity $match): bool => $match->entity->paid()));
        $kept = array_slice($shown, 0, $paid + self::UNPAID_LIMIT);

        return [
            array_map(fn (SheetMatchEntity $match): array => ['entity' => $match->entity, 'relation' => $match->relation], $kept),
            count($shown) - count($kept),
        ];
    }

    private function match(string $key, SheetKnownEntity $known): ?SheetMatchEntity
    {
        $current = $this->names->closest($key, ...$known->names);
        $old = $this->names->closest($key, ...$known->frozen) !== null;
        $relation = $this->ranked($current, $old);

        if ($relation === null) {
            return $this->similarPaid($key, $known) ? new SheetMatchEntity($known->entity, SheetNameRelation::Similar) : null;
        }

        return new SheetMatchEntity($known->entity, $relation, $old, $relation === SheetNameRelation::Spelling && $this->sameFirst($key, $known));
    }

    /** A frozen name that fits is worth more than the first and last word of a current one. */
    private function ranked(?SheetNameRelation $current, bool $old): ?SheetNameRelation
    {
        if ($old && ($current === null || $current->rank() > SheetNameRelation::OldName->rank())) {
            return SheetNameRelation::OldName;
        }

        return $current;
    }

    private function similarPaid(string $key, SheetKnownEntity $known): bool
    {
        if (! $known->entity->paid()) {
            return false;
        }

        foreach ($known->allNames() as $name) {
            if ($this->names->similar($key, $name)) {
                return true;
            }
        }

        return false;
    }

    private function sameFirst(string $key, SheetKnownEntity $known): bool
    {
        foreach ($known->names as $name) {
            if ($this->firstWord($key) === $this->firstWord($name) && $this->names->relation($key, $name) === SheetNameRelation::Spelling) {
                return true;
            }
        }

        return false;
    }

    private function firstWord(string $key): ?string
    {
        return $this->names->words($key)[0] ?? null;
    }
}
