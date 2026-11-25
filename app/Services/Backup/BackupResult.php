<?php

namespace App\Services\Backup;

final readonly class BackupResult
{
    public function __construct(
        public string $objectName,
        public int $bytes,
        public float $seconds,
        public int $pruned,
    ) {}
}
