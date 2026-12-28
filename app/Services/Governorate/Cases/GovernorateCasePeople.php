<?php

namespace App\Services\Governorate\Cases;

use App\Models\Person;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Support\NationalId;
use Illuminate\Validation\ValidationException;

/**
 * Who a governorate may add a case for (#263): a person of its own governorate with no open request, or an id the
 * registry does not hold at all (owner's decision, 2026-12-28). An id held elsewhere, or by a deleted person, is
 * refused without a name or a governorate.
 */
class GovernorateCasePeople
{
    public function __construct(
        private readonly PersonRepository $persons,
        private readonly MemberRequestRepository $requests,
    ) {}

    /**
     * @return Person|null null when nobody in the registry holds the id, so the person may be added with the case
     *
     * @throws ValidationException the id is not nine digits, is held outside the governorate, or has an open request
     */
    public function find(int $governorateId, string $typed): ?Person
    {
        $nationalId = NationalId::inspect($typed)->normalized ?? throw $this->refused('invalid_id');
        $person = $this->holder($nationalId, $governorateId);

        if ($person !== null && $this->requests->personIdsWithOpenRequest([(int) $person->getKey()]) !== []) {
            throw $this->refused('open_request');
        }

        return $person;
    }

    private function holder(string $nationalId, int $governorateId): ?Person
    {
        $own = $this->persons->activeInGovernorateByNationalIds([$nationalId], $governorateId)->first();
        if ($own !== null) {
            return $own;
        }

        // An id that fails the check digit is kept as typed, outside the unique column, so both columns are asked.
        $holder = $this->persons->findByNationalId($nationalId) ?? $this->persons->findByUncheckedId($nationalId);
        if ($holder !== null && ($holder->trashed() || (int) $holder->governorate_id !== $governorateId)) {
            throw $this->refused('held_elsewhere');
        }

        return $holder;
    }

    private function refused(string $error): ValidationException
    {
        return ValidationException::withMessages(['national_id' => (string) __('governorate_cases.errors.'.$error)]);
    }
}
