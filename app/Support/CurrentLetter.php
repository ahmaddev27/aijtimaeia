<?php

namespace App\Support;

use App\Enums\CorrespondenceKind;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;

/**
 * The one definition of the current letter of a study or a humanitarian case: a correspondence made at or after its
 * last disbursement (or any letter while it has no disbursement date), or an individual letter that was refreshed at or
 * after it. A letter from before a reverted and repeated disbursement no longer counts, so a new one may be made; the
 * old rows stay in the letters list.
 *
 * The refresh counts for an individual letter only: a day corrected to one after the letter keeps the study's letter,
 * while a group letter refreshed for one study must not become current again for another one that was paid anew.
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
                ->orWhereColumn('letter.created_at', '>=', $studyTable.'.disbursed_at')
                ->orWhere(fn (Builder $refreshed) => $refreshed
                    ->where('letter.kind', CorrespondenceKind::Individual->value)
                    ->whereColumn('letter.updated_at', '>=', $studyTable.'.disbursed_at'));
        });
    }

    /** The same rule for a letter that was already read, so a payment moment can be checked before it is stored. */
    public static function covers(?CarbonInterface $disbursedAt, CorrespondenceKind $kind, CarbonInterface $createdAt, CarbonInterface $updatedAt): bool
    {
        return $disbursedAt === null
            || $createdAt->greaterThanOrEqualTo($disbursedAt)
            || ($kind === CorrespondenceKind::Individual && $updatedAt->greaterThanOrEqualTo($disbursedAt));
    }
}
