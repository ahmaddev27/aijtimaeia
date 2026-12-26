<?php

namespace App\Repositories\Contracts;

use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\Paginator;
use Spatie\Activitylog\Models\Activity;

/** Read-only queries behind the person details page (FR-PER-01). Every query selects explicit columns. */
interface PersonDetailsRepository
{
    /** The person with a `has_open_review` flag, or null when missing or soft-deleted. */
    public function findPerson(int $personId): ?Person;

    /**
     * The person's open data-review items counted per type, from one grouped query. Only counts: the conflicting
     * values hold names, IDs and phones and never leave the review screen.
     *
     * @return array<string, int> type value => count
     */
    public function openReviewCounts(int $personId): array;

    /** @return Collection<int, PersonRole> */
    public function rolesOf(int $personId): Collection;

    /**
     * The roles of many people in one query, in the order they were added.
     *
     * @param  list<int>  $personIds
     * @return Collection<int, PersonRole>
     */
    public function rolesOfMany(array $personIds): Collection;

    /**
     * Edit history, newest first (person views are not part of it).
     *
     * @return Paginator<int, Activity>
     */
    public function history(int $personId, int $page, int $perPage): Paginator;

    /**
     * @return Paginator<int, SourceRecord>
     */
    public function sources(int $personId, int $page, int $perPage): Paginator;
}
