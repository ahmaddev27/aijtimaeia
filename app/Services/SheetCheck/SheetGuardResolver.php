<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;

/**
 * Before a row says «لم يستلم» about somebody: was a person who could be meant instead paid? Then the user is asked.
 */
final class SheetGuardResolver
{
    public function __construct(private readonly SheetCandidateMatcher $candidates) {}

    /**
     * @param  array<string, SheetMatchEntity>  $tied  who the row would otherwise mean, by ref
     * @param  array<string, SheetMatchEntity>  $others  everybody else to look at, by ref
     * @return bool true when the row now asks about a similar recipient
     */
    public function ask(SheetDraftEntity $draft, array $tied, array $others): bool
    {
        $paid = array_filter(
            array_diff_key($others, $tied),
            fn (SheetMatchEntity $match): bool => $match->entity->paid() && $match->guards(),
        );
        $draft->hidden = $draft->hidden || $this->anyHidden($paid);
        $shown = array_filter($paid, fn (SheetMatchEntity $match): bool => $match->entity->offerable);
        if ($shown === []) {
            return false;
        }

        $draft->review(SheetCheckNote::RecipientSimilar);
        $this->offer($draft, [...array_values($tied), ...array_values($shown)]);

        return true;
    }

    /** @param  array<array-key, SheetMatchEntity>  $matches */
    public function offer(SheetDraftEntity $draft, array $matches, int $more = 0): void
    {
        [$draft->candidates, $left] = $this->candidates->offered($matches, $draft->row->governorateId);
        $draft->moreCandidates = $left + $more;
    }

    /** @param  array<array-key, SheetMatchEntity>  $matches */
    public function anyHidden(array $matches): bool
    {
        return array_filter($matches, fn (SheetMatchEntity $match): bool => $match->hidden()) !== [];
    }
}
