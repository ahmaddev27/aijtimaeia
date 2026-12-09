<?php

namespace App\Services\Export;

/** The look of one kind of table cell: fill and text colour as `RRGGBB` (no #), and bold. Null keeps the shared default. */
final readonly class CellStyle
{
    public function __construct(public ?string $fill = null, public ?string $color = null, public bool $bold = false) {}
}
