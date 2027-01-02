<?php

namespace App\Services\Martyrs\Import;

final readonly class MartyrImportOptions
{
    public function __construct(
        public string $path,
        public ?int $governorateId = null,
        public ?int $maxSerial = null,
        public bool $dryRun = false,
    ) {}
}
