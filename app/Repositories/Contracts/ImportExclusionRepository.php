<?php

namespace App\Repositories\Contracts;

use App\Enums\ImportExclusionKind;
use App\Enums\RoleSource;

interface ImportExclusionRepository
{
    /** Remembers a removal; remembering the same one twice is harmless. */
    public function remember(int $personId, ImportExclusionKind $kind, ?RoleSource $source = null, string $titleNormalized = '', ?int $committeeId = null): void;

    /** Forgets every removal of this kind for the person (a user turned the flag back on). */
    public function forget(int $personId, ImportExclusionKind $kind): void;
}
