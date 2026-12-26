<?php

namespace App\Services\Correspondences;

use App\Services\Persons\PersonRoleTitleService;

/**
 * Completes what a stored letter does not hold, for the screen and for the save alike, so «حفظ وطباعة» stores exactly
 * what the page showed.
 */
class LetterLineDefaultsService
{
    public function __construct(private readonly PersonRoleTitleService $titles) {}

    /**
     * @param  list<EditableLetterLine>  $lines
     * @return list<EditableLetterLine> in the same order
     */
    public function fill(array $lines): array
    {
        $needing = array_filter($lines, fn (EditableLetterLine $line): bool => $line->needsRegistryRole());
        $roles = $this->titles->titlesOf(array_values(array_unique(array_map(
            fn (EditableLetterLine $line): int => (int) $line->personId,
            $needing,
        ))));

        return array_map(
            fn (EditableLetterLine $line): EditableLetterLine => $line->filled($line->personId === null ? null : ($roles[$line->personId] ?? null)),
            $lines,
        );
    }
}
