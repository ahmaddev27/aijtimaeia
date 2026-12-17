<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

/**
 * The one definition of the current letter of a study or a humanitarian case: a correspondence made at or after its
 * last disbursement (or any letter while it has no disbursement date). A letter from before a reverted and repeated disbursement no
 * longer counts, so a new one may be made; the old rows stay in the letters list.
 */
final class CurrentLetter
{
    /**
     * Narrows a query that joins a pivot (`correspondence_case_studies` or `correspondence_external_cases`) and
     * `correspondences as letter` to the current letters of the record whose table (or alias) is given.
     */
    public static function constrain(Builder $query, string $studyTable): Builder
    {
        return $query->where(function (Builder $inner) use ($studyTable): void {
            $inner->whereNull($studyTable.'.disbursed_at')
                ->orWhereColumn('letter.created_at', '>=', $studyTable.'.disbursed_at');
        });
    }
}
