<?php

namespace App\Services\Councils;

use App\Enums\RoleSource;

/** What persons:merge-list was asked to do. */
final readonly class CouncilsOptions
{
    /** @param  list<string>  $aliasFiles */
    public function __construct(
        public string $path,
        public RoleSource $source,
        public string $title,
        public bool $dryRun,
        public array $aliasFiles = [],
    ) {}
}
