<?php

namespace App\Services\Governorate\Cases;

use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Services\Persons\PersonViewService;
use Illuminate\Validation\ValidationException;

/**
 * What the manual form shows after the national id is typed (#263): the person's data from the registry, read-only,
 * and which of gender and marital status the registry lacks, so the form asks only for those. Nothing is stored,
 * except the person-view audit entry of a hit.
 */
class GovernorateCaseLookupService
{
    public function __construct(
        private readonly GovernorateCasePeople $people,
        private readonly GovernorateCaseAttributes $attributes,
        private readonly LookupMapCache $lookups,
        private readonly PersonViewService $views,
    ) {}

    /**
     * @return array{full_name: string, gender: string|null, birth_date: string|null, marital_status: string|null, address: string|null, phone_primary: string|null, task_title: string|null, missing: list<string>}
     *
     * @throws ValidationException the id is not in the governorate's structure, or the person has an open request
     */
    public function find(User $account, string $typed): array
    {
        $person = $this->people->addable($account->portalGovernorateId(), $typed);
        // The registry data leaves the system here, so it is audited like a staff person view (internal ids only).
        $this->views->record((int) $person->getKey(), $account->getKey());
        $taskId = $person->getAttributes()['org_task_id'] ?? null;

        return [
            'full_name' => (string) $person->full_name,
            'gender' => $person->gender?->label(),
            'birth_date' => $person->birth_date?->format('Y-m-d'),
            'marital_status' => $person->marital_status?->label($person->gender),
            'address' => $person->address,
            'phone_primary' => $person->phone_primary,
            'task_title' => $taskId === null ? null : ($this->lookups->orgTasks()[(int) $taskId] ?? null),
            'missing' => $this->attributes->missing($person, []),
        ];
    }
}
