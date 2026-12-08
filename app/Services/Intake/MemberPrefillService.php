<?php

namespace App\Services\Intake;

use App\Models\Person;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Lookups\LookupMapCache;

/**
 * The values the public form opens with (FR-INT-11): the verified member's own record, read by primary key from the
 * person id held in the verified session state. Nothing here is cached, logged or audited, and the registry is never
 * written: the member edits the values and the request stores what was typed. `task_title` is the org task's name.
 */
class MemberPrefillService
{
    private const TASK_TITLE_LIMIT = 255;

    public function __construct(
        private readonly PersonRepository $persons,
        private readonly LookupMapCache $lookups,
    ) {}

    /**
     * @return array{full_name: string, gender: string, birth_date: string, marital_status: string, address: string, phone_primary: string, task_title: string}
     */
    public function forPerson(int $personId): array
    {
        $person = $this->persons->findForIntakePrefill($personId);

        return $person === null ? $this->blank() : $this->fields($person);
    }

    /**
     * @return array{full_name: string, gender: string, birth_date: string, marital_status: string, address: string, phone_primary: string, task_title: string}
     */
    private function fields(Person $person): array
    {
        $task = $person->org_task_id === null ? null : ($this->lookups->orgTasks()[$person->org_task_id] ?? null);

        return [
            'full_name' => (string) $person->full_name,
            'gender' => $person->gender?->value ?? '',
            'birth_date' => $person->birth_date?->format('Y-m-d') ?? '',
            'marital_status' => $person->marital_status?->value ?? '',
            'address' => (string) $person->address,
            'phone_primary' => (string) $person->phone_primary,
            'task_title' => mb_substr((string) $task, 0, self::TASK_TITLE_LIMIT),
        ];
    }

    /**
     * @return array{full_name: string, gender: string, birth_date: string, marital_status: string, address: string, phone_primary: string, task_title: string}
     */
    private function blank(): array
    {
        return ['full_name' => '', 'gender' => '', 'birth_date' => '', 'marital_status' => '', 'address' => '', 'phone_primary' => '', 'task_title' => ''];
    }
}
