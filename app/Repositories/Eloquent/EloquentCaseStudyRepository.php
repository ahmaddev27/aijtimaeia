<?php

namespace App\Repositories\Eloquent;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Support\Collection;

class EloquentCaseStudyRepository implements CaseStudyRepository
{
    private const LIST_COLUMNS = ['id', 'person_id', 'outgoing_number', 'outgoing_year', 'person_snapshot', 'amount', 'currency', 'status', 'letter_date'];

    private const INSERT_CHUNK = 1000;

    private const OUTCOME_COLUMNS = ['id', 'status', 'amount', 'currency', 'proposed_amount', 'proposed_currency'];

    private const AUDIT_COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'family_size', 'housing_type',
        'rent_amount', 'rent_currency', 'proposed_amount', 'proposed_currency', 'status', 'sender_type', 'sender_name',
    ];

    private const SHOW_COLUMNS = [
        'id', 'person_id', 'governorate_id', 'outgoing_number', 'outgoing_year', 'letter_date',
        'person_snapshot', 'task_title', 'sender_type', 'sender_committee_id', 'sender_name', 'family_size', 'housing_type', 'housing_condition', 'rent_amount', 'rent_currency',
        'case_description', 'amount', 'currency', 'budget_fund_id', 'budget_governorate_id', 'proposed_amount', 'proposed_currency', 'status', 'disbursed_at', 'disbursed_by', 'rejected_at', 'rejected_by',
        'rejection_reason', 'created_by', 'created_at', 'updated_at',
    ];

    private const REPEAT_COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'person_snapshot', 'task_title', 'family_size', 'housing_type', 'housing_condition',
        'rent_amount', 'rent_currency', 'case_description', 'sender_type', 'sender_committee_id', 'sender_name',
        'amount', 'currency', 'budget_fund_id', 'budget_governorate_id', 'status', 'disbursed_at',
    ];

    private const PERSON_COLUMNS = [
        'id', 'national_id', 'national_id_raw', 'id_status', 'full_name', 'gender', 'birth_date', 'marital_status', 'address',
        'phone_primary', 'governorate_id', 'sector_id', 'region_id', 'org_task_id', 'deleted_at',
    ];

    public function previousForPerson(int $personId, int $beforeId, int $limit): Collection
    {
        return CaseStudy::query()
            ->select(self::LIST_COLUMNS)
            ->where('person_id', $personId)
            ->where('id', '<', $beforeId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();
    }

    public function othersForPerson(int $personId, int $exceptId, int $limit): Collection
    {
        return CaseStudy::query()
            ->select(self::LIST_COLUMNS)
            ->where('person_id', $personId)
            ->where('id', '!=', $exceptId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();
    }

    public function ofPersonWithStatus(int $personId, CaseStudyStatus $status, int $limit): Collection
    {
        return CaseStudy::query()
            ->select(self::LIST_COLUMNS)
            ->where('person_id', $personId)
            ->where('status', $status->value)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    public function insert(array $attributes): CaseStudy
    {
        return CaseStudy::query()->create($attributes);
    }

    public function insertMany(array $rows): void
    {
        $now = now()->toDateTimeString();

        foreach (array_chunk($rows, self::INSERT_CHUNK) as $chunk) {
            CaseStudy::query()->insert(array_map(
                fn (array $row): array => [...$row, 'person_snapshot' => Json::encode($row['person_snapshot']), 'created_at' => $now, 'updated_at' => $now],
                $chunk,
            ));
        }
    }

    public function ofNumberBlock(int $year, int $first, int $last): Collection
    {
        return CaseStudy::query()
            ->select(self::AUDIT_COLUMNS)
            ->where('outgoing_year', $year)
            ->whereBetween('outgoing_number', [$first, $last])
            ->orderBy('outgoing_number')
            ->get();
    }

    public function outcomesOfLetter(int $letterId): Collection
    {
        $requestByStudy = $this->linksQuery($letterId)->pluck('id', 'case_study_id');

        if ($requestByStudy->isEmpty()) {
            return new Collection;
        }

        return CaseStudy::query()
            ->select(self::OUTCOME_COLUMNS)
            ->whereIn('id', $requestByStudy->keys()->all())
            ->get()
            ->each(fn (CaseStudy $study) => $study->setAttribute('request_id', (int) $requestByStudy[$study->id]));
    }

    /**
     * The requests of the letter that made a study, read by the letter's index; public so the EXPLAIN test reads the
     * plan of the real statement. Two plain keyed reads instead of a join: the letter is at most a hundred requests.
     *
     * @return Builder<MemberRequest>
     */
    public function linksQuery(int $letterId): Builder
    {
        return MemberRequest::query()->select(['id', 'case_study_id'])->where('letter_id', $letterId)->whereNotNull('case_study_id');
    }

    public function findForShow(int $id): ?CaseStudy
    {
        return CaseStudy::query()
            ->select(self::SHOW_COLUMNS)
            ->with(['creator:id,name', 'disburser:id,name', 'rejecter:id,name'])
            ->find($id);
    }

    public function findForRepeat(int $id): ?CaseStudy
    {
        return CaseStudy::query()->select(self::REPEAT_COLUMNS)->find($id);
    }

    public function lockForRepeat(int $id): ?CaseStudy
    {
        return CaseStudy::query()->select(self::REPEAT_COLUMNS)->whereKey($id)->lockForUpdate()->first();
    }

    public function countDisbursedOfPerson(int $personId, bool $lock = false): int
    {
        $query = CaseStudy::query()->where('person_id', $personId)->where('status', CaseStudyStatus::Disbursed->value);

        return ($lock ? $query->lockForUpdate() : $query)->count();
    }

    public function existsForPerson(int $personId): bool
    {
        return CaseStudy::query()->where('person_id', $personId)->exists();
    }

    public function personByNationalId(string $nationalId): ?Person
    {
        return Person::withTrashed()->select(self::PERSON_COLUMNS)->where('national_id', $nationalId)->first();
    }

    public function personById(int $id): ?Person
    {
        return Person::withTrashed()->select(self::PERSON_COLUMNS)->find($id);
    }
}
