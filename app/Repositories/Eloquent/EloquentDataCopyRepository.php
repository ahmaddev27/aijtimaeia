<?php

namespace App\Repositories\Eloquent;

use App\Enums\LookupType;
use App\Models\Person;
use App\Models\PersonRole;
use App\Repositories\Contracts\DataCopyRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\LazyCollection;

class EloquentDataCopyRepository implements DataCopyRepository
{
    private const PERSON_COLUMNS = [
        'id', 'national_id', 'id_status', 'full_name', 'gender', 'birth_date', 'marital_status', 'address',
        'phone_primary', 'phone_secondary', 'governorate_id', 'sector_id', 'region_id', 'org_task_id',
        'is_verified', 'is_leadership', 'in_allowance_list', 'source', 'created_at', 'updated_at',
    ];

    public function personBatch(int $afterId, int $limit): array
    {
        return Person::query()
            ->select(self::PERSON_COLUMNS)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->all();
    }

    public function roleBatch(int $afterId, int $limit): array
    {
        return PersonRole::query()
            ->join('persons', 'persons.id', '=', 'person_roles.person_id')
            ->whereNull('persons.deleted_at')
            ->where('person_roles.id', '>', $afterId)
            ->orderBy('person_roles.id')
            ->limit($limit)
            ->get([
                'person_roles.id', 'person_roles.title', 'person_roles.committee_id', 'person_roles.source',
                'persons.national_id as person_national_id', 'persons.full_name as person_name',
            ])
            ->all();
    }

    public function lookupRows(LookupType $type): LazyCollection
    {
        /** @var Model $model */
        $model = new ($type->modelClass());

        return $model->newQuery()->select($this->lookupColumns($type))->orderBy('id')->cursor();
    }

    public function countPersons(): int
    {
        return Person::withTrashed()->count();
    }

    public function countRoles(): int
    {
        return PersonRole::query()->count();
    }

    /** @return list<string> */
    private function lookupColumns(LookupType $type): array
    {
        return match ($type) {
            LookupType::Sector => ['id', 'name', 'governorate_id', 'is_active'],
            LookupType::Region => ['id', 'name', 'sector_id', 'is_active'],
            default => ['id', 'name', 'is_active'],
        };
    }
}
