<?php

namespace App\Services\ExternalCases;

use App\Models\ExternalPerson;
use App\Services\Lookups\LookupMapCache;

/**
 * The `person_snapshot` of a request: the person as the letter prints them, with the governorate as text so the
 * letter stays the same when the lookup is renamed. Rebuilt from the current person while the request is pending.
 */
class ExternalPersonSnapshotBuilder
{
    public function __construct(private readonly LookupMapCache $lookups) {}

    /** @return array<string, string|null> */
    public function build(ExternalPerson $person): array
    {
        return [
            'national_id' => $person->national_id,
            'id_status' => $person->id_status->value,
            'full_name' => $person->full_name,
            'gender' => $person->gender?->value,
            'birth_date' => $person->birth_date?->format('Y-m-d'),
            'marital_status' => $person->marital_status?->value,
            'address' => $person->address,
            'phone' => $person->phone,
            'governorate' => $this->lookups->governorates()[$person->governorate_id] ?? null,
        ];
    }
}
