<?php

namespace App\Repositories\Eloquent;

use App\Enums\AuditLogName;
use App\Enums\DataReviewStatus;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use App\Repositories\Contracts\PersonDetailsRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\Paginator;
use Spatie\Activitylog\Models\Activity;

class EloquentPersonDetailsRepository implements PersonDetailsRepository
{
    private const PERSON_COLUMNS = [
        'id', 'national_id', 'national_id_raw', 'id_status', 'full_name', 'gender', 'birth_date', 'marital_status',
        'address', 'phone_primary', 'phone_secondary', 'governorate_id', 'sector_id', 'region_id', 'org_task_id',
        'is_verified', 'is_leadership', 'in_allowance_list', 'source', 'other_names', 'created_at', 'updated_at',
    ];

    public function findPerson(int $personId): ?Person
    {
        return Person::query()
            ->select(self::PERSON_COLUMNS)
            ->selectRaw(
                'exists(select 1 from data_reviews where data_reviews.person_id = persons.id and data_reviews.status = ?) as has_open_review',
                [DataReviewStatus::Open->value],
            )
            ->find($personId);
    }

    public function openReviewCounts(int $personId): array
    {
        return DataReview::query()
            ->toBase()
            ->where('person_id', $personId)
            ->where('status', DataReviewStatus::Open->value)
            ->groupBy('type')
            ->selectRaw('type, count(*) as total')
            ->pluck('total', 'type')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();
    }

    public function rolesOf(int $personId): Collection
    {
        return $this->rolesOfManyQuery([$personId])->get();
    }

    public function rolesOfMany(array $personIds): Collection
    {
        return $this->rolesOfManyQuery($personIds)->get();
    }

    /**
     * The statement of `rolesOfMany()`, public so the EXPLAIN test reads the plan of the real query. The person comes
     * first in the order: by the id alone MySQL may walk the whole table along its primary key to save the sort.
     *
     * @param  list<int>  $personIds
     * @return Builder<PersonRole>
     */
    public function rolesOfManyQuery(array $personIds): Builder
    {
        return PersonRole::query()
            ->select(['id', 'person_id', 'source', 'title', 'org_task_id', 'committee_id'])
            ->whereIn('person_id', $personIds)
            ->orderBy('person_id')
            ->orderBy('id');
    }

    public function history(int $personId, int $page, int $perPage): Paginator
    {
        return Activity::query()
            ->with('causer:id,name')
            ->where('subject_type', (new Person)->getMorphClass())
            ->where('subject_id', $personId)
            ->where('log_name', '!=', AuditLogName::PersonView->value)
            ->orderByDesc('id')
            ->simplePaginate($perPage, ['*'], 'history_page', $page);
    }

    public function sources(int $personId, int $page, int $perPage): Paginator
    {
        return SourceRecord::query()
            ->select(['id', 'source', 'source_file', 'sheet_name', 'row_number', 'raw_data', 'outcome', 'created_at'])
            ->where('person_id', $personId)
            ->orderByDesc('id')
            ->simplePaginate($perPage, ['*'], 'sources_page', $page);
    }
}
