<?php

namespace App\Services\ExternalCases;

use App\Enums\IdStatus;
use App\Enums\Permission;
use App\Models\ExternalPerson;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Repositories\Contracts\ExternalPersonRepository;
use App\Support\GovernorateAccess;
use App\Support\NationalId;
use Illuminate\Validation\ValidationException;

/**
 * Answers the entry form's first step: who is this national id. The answer is one of four states:
 * `structure` (the id belongs to the organisational structure: the flag only, nothing about the person),
 * `other_governorate` (a person of a governorate the user cannot reach: the flag only, no data),
 * `found` (the person's data and previous requests) and `new`. Nothing here logs the id or the name.
 */
class ExternalPersonLookupService
{
    public function __construct(
        private readonly ExternalPersonRepository $persons,
        private readonly ExternalCaseRepository $cases,
        private readonly ExternalCasePresenter $presenter,
    ) {}

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException when the text is not a usable id
     */
    public function byNationalId(string $raw, User $user): array
    {
        $id = NationalId::inspect($raw);
        $id->normalized !== null || throw ValidationException::withMessages(['national_id' => __('external_cases.errors.id_unusable')]);

        if ($this->persons->existsInStructure($id->normalized)) {
            return ['state' => 'structure', 'message' => __('external_cases.lookup.structure')];
        }

        $person = $this->persons->findByNationalId($id->normalized);

        return match (true) {
            $person === null => $this->newPerson($id->status),
            ! GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, (int) $person->governorate_id) => ['state' => 'other_governorate', 'message' => __('external_cases.lookup.other_governorate')],
            default => $this->found($person, $user),
        };
    }

    /** @return array<string, mixed> */
    private function newPerson(IdStatus $status): array
    {
        return ['state' => 'new', 'message' => $this->idWarning($status), 'id_status' => $this->statusPayload($status)];
    }

    /** @return array<string, mixed> */
    private function found(ExternalPerson $person, User $user): array
    {
        $limit = (int) config('letter.previous_letters_limit', 50);

        return [
            'state' => 'found',
            'message' => $this->idWarning($person->id_status),
            'id_status' => $this->statusPayload($person->id_status),
            'person' => [
                'national_id' => $person->national_id,
                'full_name' => $person->full_name,
                'gender' => $person->gender?->value,
                'birth_date' => $person->birth_date?->format('Y-m-d'),
                'marital_status' => $person->marital_status?->value,
                'phone' => $person->phone,
                'governorate_id' => $person->governorate_id,
                'address' => $person->address,
            ],
            'previous_cases' => $this->cases->ofPerson((int) $person->getKey(), null, $limit, $user)->map($this->presenter->alertRow(...))->values()->all(),
        ];
    }

    /** @return array{value: string, label: string} */
    private function statusPayload(IdStatus $status): array
    {
        return ['value' => $status->value, 'label' => $status->label()];
    }

    private function idWarning(IdStatus $status): ?string
    {
        return $status === IdStatus::Valid ? null : __('external_cases.lookup.id_not_valid', ['status' => $status->label()]);
    }
}
