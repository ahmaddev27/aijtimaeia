<?php

namespace App\Services\Governorate\Cases;

use App\Models\Person;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\CaseStudies\StudyMonthGuard;
use App\Support\BusinessTime;
use App\Support\NationalId;
use Illuminate\Validation\ValidationException;

/**
 * Who a governorate may add a case for (#263): a person of its own governorate with no open request and no
 * study this month (owner's decision, 2027-01-02: once a month), or an id the registry does not hold at all (2026-12-28). An id held elsewhere, or by a deleted person, is
 * refused without a name or a governorate.
 */
class GovernorateCasePeople
{
    public function __construct(
        private readonly PersonRepository $persons,
        private readonly MemberRequestRepository $requests,
        private readonly StudyMonthGuard $month,
    ) {}

    /**
     * @return Person|null null when nobody in the registry holds the id, so the person may be added with the case
     *
     * @throws ValidationException the id is not nine digits, is held outside the governorate, has an open request, or has a study this month
     */
    public function find(int $governorateId, string $typed): ?Person
    {
        $nationalId = NationalId::inspect($typed)->normalized ?? throw $this->refused('invalid_id');
        $person = $this->holder($nationalId, $governorateId);

        if ($person !== null) {
            $this->assertFree((int) $person->getKey());
        }

        return $person;
    }

    /**
     * The person read again under a row lock, so a correction never reaches someone who left the governorate meanwhile.
     *
     * @throws ValidationException the person was deleted or moved since the check
     */
    public function lockOwn(Person $person, int $governorateId): Person
    {
        $locked = $this->persons->lockById((int) $person->getKey());

        return $locked->trashed() || (int) $locked->governorate_id !== $governorateId ? throw $this->refused('held_elsewhere') : $locked;
    }

    private function assertFree(int $personId): void
    {
        if ($this->requests->personIdsWithOpenRequest([$personId]) !== []) {
            throw $this->refused('open_request');
        }

        $today = BusinessTime::today()->toDateString();
        if ($this->month->taken([$personId], $today) !== []) {
            throw ValidationException::withMessages(['national_id' => $this->month->message($today)]);
        }
    }

    private function holder(string $nationalId, int $governorateId): ?Person
    {
        // An id that fails the check digit is kept as typed, outside the unique column, so both columns are asked.
        $own = $this->persons->activeInGovernorateByNationalIds([$nationalId], $governorateId)->first()
            ?? $this->persons->uncheckedInGovernorateByNationalIds([$nationalId], $governorateId)->first();
        if ($own !== null) {
            return $own;
        }

        $elsewhere = $this->persons->findByNationalId($nationalId) ?? $this->persons->findByUncheckedId($nationalId);

        return $elsewhere === null ? null : throw $this->refused('held_elsewhere');
    }

    private function refused(string $error): ValidationException
    {
        return ValidationException::withMessages(['national_id' => (string) __('governorate_cases.errors.'.$error)]);
    }
}
