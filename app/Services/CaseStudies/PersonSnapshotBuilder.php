<?php

namespace App\Services\CaseStudies;

use App\Models\Person;
use App\Services\Lookups\LookupMapCache;

/**
 * The `person_snapshot` of a study (DATA_MODEL 9.5): the person as the letter prints them, with the lookup names as
 * text so the letter stays the same when a lookup value is renamed. Built from the person after any update, and
 * again from the person's current data when a pending study is edited (FR-LTR-09).
 */
class PersonSnapshotBuilder
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /** @return array<string, string|null> */
    public function build(Person $person, ?string $taskTitle): array
    {
        return [
            'national_id' => $person->national_id ?? $person->national_id_raw,
            'id_status' => $person->id_status->value,
            'full_name' => $person->full_name,
            'gender' => $person->gender?->value,
            'birth_date' => $person->birth_date?->format('Y-m-d'),
            'marital_status' => $person->marital_status?->value,
            'address' => $person->address,
            'phone_primary' => $person->phone_primary,
            'governorate' => $this->lookups->governorates()[$person->governorate_id] ?? null,
            'sector' => $this->lookups->sectors()[$person->sector_id][0] ?? null,
            'region' => $this->lookups->regions()[$person->region_id][0] ?? null,
            'task_title' => $taskTitle,
        ];
    }
}
