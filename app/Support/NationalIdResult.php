<?php

namespace App\Support;

use App\Enums\IdStatus;

final readonly class NationalIdResult
{
    public function __construct(
        public ?string $normalized,
        public IdStatus $status,
        public ?string $raw,
    ) {}
}
