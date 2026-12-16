<?php

namespace App\Repositories\Contracts;

use App\Models\CaseStudy;
use App\Models\Person;
use App\Services\CaseStudies\CaseStudyListFilters;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\LazyCollection;

/**
 * Read-only queries behind the case-study list, its export and the person's studies tab.
 * Every query selects explicit columns and never reads `person_snapshot`; names come from separate lookups.
 */
interface CaseStudyListRepository
{
    public const SORTS = ['letter_date', 'id'];

    /**
     * One page of the list. $sort must be one of SORTS: the caller validates it, the repository refuses anything else.
     *
     * @return LengthAwarePaginator<int, CaseStudy>
     */
    public function paginate(CaseStudyListFilters $filters, string $sort, string $direction, int $perPage): LengthAwarePaginator;

    /**
     * Every matching study, newest id first, read in chunks so memory stays flat (the export).
     *
     * @return LazyCollection<int, CaseStudy>
     */
    public function stream(CaseStudyListFilters $filters, int $chunk = 1000): LazyCollection;

    /**
     * The live studies of one person, newest first, capped (the person's studies tab).
     *
     * @return list<CaseStudy>
     */
    public function ofPerson(int $personId, int $limit): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, string> user id => name, one query
     */
    public function creatorNames(array $ids): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, string> person id => full name (soft-deleted people included), one query
     */
    public function personNames(array $ids): array;

    /**
     * The name, ID, phone and organisational columns of people (soft-deleted included), one query by primary key.
     *
     * @param  list<int>  $ids
     * @return array<int, Person> person id => person holding only id, full_name, national_id, national_id_raw, phone_primary, phone_secondary, governorate_id, sector_id, region_id, org_task_id
     */
    public function personContacts(array $ids): array;

    /** @return list<array{id: int, name: string}> the users offered by the creator filter */
    public function creatorOptions(): array;
}
