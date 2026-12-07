<?php

namespace App\Repositories\Eloquent;

use App\Models\ExternalPerson;
use App\Repositories\Contracts\ExternalPersonRepository;

class EloquentExternalPersonRepository implements ExternalPersonRepository
{
    private const COLUMNS = [
        'id', 'national_id', 'id_status', 'full_name', 'search_name', 'gender', 'birth_date', 'marital_status',
        'phone', 'governorate_id', 'address', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at',
    ];

    public function find(int $id): ?ExternalPerson
    {
        return ExternalPerson::query()->select(self::COLUMNS)->find($id);
    }

    public function findByNationalId(string $nationalId): ?ExternalPerson
    {
        return ExternalPerson::withTrashed()->select(self::COLUMNS)->where('national_id', $nationalId)->first();
    }

    public function create(array $attributes): ExternalPerson
    {
        return ExternalPerson::query()->create($attributes);
    }

    public function update(ExternalPerson $person, array $attributes): ExternalPerson
    {
        $person->fill($attributes)->save();

        return $person;
    }
}
