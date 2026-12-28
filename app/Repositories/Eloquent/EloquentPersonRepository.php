<?php

namespace App\Repositories\Eloquent;

use App\Enums\IdStatus;
use App\Models\Governorate;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
use App\Repositories\Contracts\PersonRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class EloquentPersonRepository implements PersonRepository
{
    public function lockById(int $id): Person
    {
        return Person::withTrashed()->lockForUpdate()->findOrFail($id);
    }

    public function lockActiveByIds(array $ids): Collection
    {
        return Person::query()
            ->select(['id', 'national_id', 'national_id_raw', 'id_status', 'full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary', 'governorate_id', 'sector_id', 'region_id'])
            ->whereKey($ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
    }

    public function nationalIdTakenByOther(string $nationalId, int $exceptPersonId): bool
    {
        return Person::withTrashed()
            ->where('national_id', $nationalId)
            ->where('id', '!=', $exceptPersonId)
            ->exists();
    }

    public function findByNationalId(string $nationalId): ?Person
    {
        return Person::withTrashed()->where('national_id', $nationalId)->first();
    }

    public function findByUncheckedId(string $nationalId): ?Person
    {
        // The raw id has no index of its own; the status index narrows the read to the few failed ids.
        return Person::withTrashed()
            ->where('id_status', IdStatus::InvalidChecksum->value)
            ->where('national_id_raw', $nationalId)
            ->orderBy('deleted_at')
            ->orderBy('id')
            ->first();
    }

    public function activeIdInGovernorateByNationalId(string $nationalId, int $governorateId): ?int
    {
        $id = Person::query()
            ->where('national_id', $nationalId)
            ->where('governorate_id', $governorateId)
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    public function activeInGovernorateByNationalIds(array $nationalIds, int $governorateId): Collection
    {
        return Person::query()
            ->select(['id', 'national_id', 'full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary', 'governorate_id', 'sector_id', 'region_id', 'org_task_id'])
            ->whereIn('national_id', $nationalIds)
            ->where('governorate_id', $governorateId)
            ->get();
    }

    public function uncheckedInGovernorateByNationalIds(array $nationalIds, int $governorateId): Collection
    {
        return Person::query()
            ->select(['id', 'national_id', 'national_id_raw', 'full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary', 'governorate_id', 'sector_id', 'region_id', 'org_task_id'])
            ->where('id_status', IdStatus::InvalidChecksum->value)
            ->whereIn('national_id_raw', $nationalIds)
            ->where('governorate_id', $governorateId)
            ->orderBy('id')
            ->get();
    }

    public function isActiveInGovernorate(int $personId, int $governorateId): bool
    {
        return Person::query()->whereKey($personId)->where('governorate_id', $governorateId)->exists();
    }

    public function findForIntakePrefill(int $id): ?Person
    {
        return Person::query()
            ->select(['id', 'full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary', 'org_task_id'])
            ->find($id);
    }

    public function labelsByIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Person::withTrashed()->whereKey($ids)->get(['id', 'full_name', 'national_id'])
            ->mapWithKeys(fn (Person $person): array => [$person->id => ['name' => (string) $person->full_name, 'national_id' => $person->national_id]])
            ->all();
    }

    public function findActive(int $id): ?Person
    {
        return Person::query()->find($id);
    }

    public function create(array $attributes): Person
    {
        return Person::query()->create($attributes);
    }

    public function hasLiveCaseStudy(Person $person): bool
    {
        return $person->caseStudies()->exists();
    }

    public function hasMemberRequest(Person $person): bool
    {
        return MemberRequest::query()->where('person_id', $person->getKey())->exists();
    }

    public function softDelete(Person $person): void
    {
        $person->delete();
    }

    public function restore(Person $person): void
    {
        $person->restore();
    }

    public function update(Person $person, array $attributes): Person
    {
        $person->fill($attributes)->save();

        return $person;
    }

    public function governorateIdByName(string $normalizedName): ?int
    {
        return $this->onlyId(Governorate::query()->where('name_normalized', $normalizedName));
    }

    public function sectorIdByName(string $normalizedName, ?int $governorateId): ?int
    {
        return $this->onlyId(Sector::query()
            ->where('name_normalized', $normalizedName)
            ->when($governorateId, fn (Builder $query, int $id) => $query->where('governorate_id', $id)));
    }

    public function regionIdByName(string $normalizedName, ?int $sectorId): ?int
    {
        return $this->onlyId(Region::query()
            ->where('name_normalized', $normalizedName)
            ->when($sectorId, fn (Builder $query, int $id) => $query->where('sector_id', $id)));
    }

    public function hierarchyIsConsistent(?int $governorateId, ?int $sectorId, ?int $regionId): bool
    {
        $sectorFits = $sectorId === null || $governorateId === null
            || Sector::query()->whereKey($sectorId)->where('governorate_id', $governorateId)->exists();
        $regionFits = $regionId === null || $sectorId === null
            || Region::query()->whereKey($regionId)->where('sector_id', $sectorId)->exists();

        return $sectorFits && $regionFits;
    }

    /** @param  Builder<covariant Model>  $query */
    private function onlyId(Builder $query): ?int
    {
        $ids = $query->limit(2)->pluck('id');

        return $ids->count() === 1 ? (int) $ids->first() : null;
    }
}
