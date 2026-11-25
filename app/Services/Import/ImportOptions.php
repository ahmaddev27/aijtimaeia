<?php

namespace App\Services\Import;

/** What the persons:import command was asked to do. File names are optional: the patterns in config/import.php fill the gaps. */
final class ImportOptions
{
    public function __construct(
        public readonly string $path,
        public readonly bool $dryRun = false,
        public readonly ?string $main = null,
        public readonly ?string $allowance = null,
        public readonly ?string $leadership = null,
        public readonly ?string $aliases = null,
    ) {}
}
