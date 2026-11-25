<?php

namespace App\Services\Export;

use App\Models\User;

/**
 * Who exports. Built from a user, the manager checks the definition's permissions itself. A trusted actor
 * comes from a route that already checked them through its `permission:` middleware (the older export URLs).
 */
final readonly class ExportActor
{
    private function __construct(public int $id, public string $name, public ?User $user) {}

    public static function fromUser(User $user): self
    {
        return new self((int) $user->getKey(), (string) $user->name, $user);
    }

    public static function trusted(int $id, string $name): self
    {
        return new self($id, $name, null);
    }
}
