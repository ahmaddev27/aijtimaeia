<?php

namespace App\Repositories\Contracts;

use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Services\Search\SearchQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * The case studies a correspondence may list: only those whose status is «تم الصرف» (decision of 2026-12-09, #280).
 * Only the columns a letter or a row needs are read.
 */
interface CorrespondenceStudyRepository
{
    /**
     * One page of the eligible studies of one currency (of one governorate too, when one is given), newest first,
     * optionally narrowed to the persons a name, national id or phone search matches.
     *
     * @return LengthAwarePaginator<int, CaseStudy>
     */
    public function eligiblePage(?int $governorateId, Currency $currency, SearchQuery $person, int $perPage): LengthAwarePaginator;

    /**
     * The eligible studies among these ids, locked for the rest of the transaction, so the amounts read here
     * are the ones the letter keeps. A study that is not eligible is simply missing from the result.
     *
     * @param  list<int>  $ids
     * @return Collection<int, CaseStudy>
     */
    public function lockEligible(array $ids): Collection;
}
