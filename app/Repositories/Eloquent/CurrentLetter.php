<?php

namespace App\Repositories\Eloquent;

use Illuminate\Database\Query\Builder;

/**
 * The one definition of a study's current letter: a correspondence made at or after the study's last disbursement
 * (or any letter while it has no disbursement date). A letter from before a reverted and repeated disbursement no
 * longer counts, so a new one may be made; the old rows stay in the letters list.
 */
final class CurrentLetter
{
    /**
     * Narrows a query that joins `correspondence_case_studies as pivot` and `correspondences as letter` to the
     * current letters of the study whose table (or alias) is given.
     */
    public static function constrain(Builder $query, string $studyTable): Builder
    {
        return $query->where(function (Builder $inner) use ($studyTable): void {
            $inner->whereNull($studyTable.'.disbursed_at')
                ->orWhereColumn('letter.created_at', '>=', $studyTable.'.disbursed_at');
        });
    }
}
