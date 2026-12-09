<?php

namespace App\Services\Intake;

/**
 * Who stands behind a group of tickets: the staff who made or revoked them (names) and, for a user who may see
 * persons, who used them (name and national id). A user without `persons.view` gets no person at all.
 */
final readonly class IntakeTicketPeople
{
    /**
     * @param  array<int, string>  $users  name by user id
     * @param  array<int, array{name: string, national_id: string|null}>  $persons  by person id
     */
    public function __construct(private array $users = [], private array $persons = []) {}

    public function user(?int $id): ?string
    {
        return $id === null ? null : ($this->users[$id] ?? null);
    }

    /** @return array{name: string, national_id: string|null}|null */
    public function person(?int $id): ?array
    {
        return $id === null ? null : ($this->persons[$id] ?? null);
    }
}
