<?php

namespace App\Services\Export;

use Closure;

/** An export that passed every check and holds its lock; `stream` writes the file and frees the lock. */
final readonly class PreparedExport
{
    /** @param  Closure(): mixed  $stream */
    public function __construct(
        public string $fileName,
        public string $contentType,
        public Closure $stream,
    ) {}
}
