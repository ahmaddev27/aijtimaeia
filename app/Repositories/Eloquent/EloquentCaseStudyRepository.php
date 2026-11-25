<?php

namespace App\Repositories\Eloquent;

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyRepository;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Models\Activity;

class EloquentCaseStudyRepository implements CaseStudyRepository
{
    private const LIST_COLUMNS = ['id', 'person_id', 'outgoing_number', 'outgoing_year', 'person_snapshot', 'amount', 'currency', 'status', 'letter_date'];

    private const SHOW_COLUMNS = [
        'id', 'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'recipient_name', 'recipient_title', 'signatory_name',
        'person_snapshot', 'task_title', 'family_size', 'housing_type', 'housing_condition', 'rent_amount', 'rent_currency',
        'case_description', 'amount', 'currency', 'status', 'disbursed_at', 'disbursed_by', 'rejected_at', 'rejected_by',
        'rejection_reason', 'created_by', 'created_at', 'updated_at',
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

    public function findForShow(int $id): ?CaseStudy
    {
        return CaseStudy::query()
            ->select(self::SHOW_COLUMNS)
            ->with(['creator:id,name', 'disburser:id,name', 'rejecter:id,name'])
            ->find($id);
    }

    public function history(int $id, int $page, int $perPage): Paginator
    {
        return Activity::query()
            ->with('causer:id,name')
            ->where('subject_type', (new CaseStudy)->getMorphClass())
            ->where('subject_id', $id)
            ->where('log_name', AuditLogName::CaseStudy->value)
            ->orderByDesc('id')
            ->simplePaginate($perPage, ['*'], 'history_page', $page);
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
