<?php

namespace App\Services\SheetCheck;

/** One worksheet as it was read: the rows that hold something, by their Excel row number. */
final readonly class RawSheet
{
    /**
     * @param  array<int, list<mixed>>  $rows  Excel row number => cells (string, int, float, bool, DateTimeInterface or null)
     */
    public function __construct(public array $rows, public int $width) {}
}
