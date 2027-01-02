<?php

namespace App\Services\Martyrs\Import;

/** Where each field of the list sits: the header row and the column index per field. */
final readonly class MartyrColumns
{
    /** @param  array<string, int>  $indexes  field => column index */
    public function __construct(public int $headerRow, private array $indexes) {}

    /** @param  list<mixed>  $cells */
    public function cell(array $cells, string $field): mixed
    {
        $index = $this->indexes[$field] ?? null;

        return $index === null ? null : ($cells[$index] ?? null);
    }
}
