<?php

namespace App\Services\Governorate\Cases;

use App\Models\Person;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Support\NationalId;
use Illuminate\Validation\ValidationException;

/**
 * Who a governorate may add (#263): a person of the registry who belongs to its own governorate and has no open
 * request. The governorate is always the account's; an id of another governorate answers like an unknown id, so the
 * answer never tells that the person exists elsewhere.
 */
class GovernorateCasePeople
{
    public function __construct(
        private readonly PersonRepository $persons,
        private readonly MemberRequestRepository $requests,
    ) {}

    /** The nine digits of a typed id, or null when it is not an id at all. */
    public function normalize(string $typed): ?string
    {
        return NationalId::inspect($typed)->normalized;
    }

    /**
     * @throws ValidationException the id is not in the governorate's structure, or the person has an open request
     */
    public function addable(int $governorateId, string $typed, string $field = 'national_id'): Person
    {
        $normalized = $this->normalize($typed);
        $person = $normalized === null ? null : $this->persons->activeInGovernorateByNationalIds([$normalized], $governorateId)->first();
        $person !== null || throw ValidationException::withMessages([$field => (string) __('governorate_cases.errors.not_in_governorate')]);
        $this->requests->personIdsWithOpenRequest([(int) $person->getKey()]) === []
            || throw ValidationException::withMessages([$field => (string) __('governorate_cases.errors.open_request')]);

        return $person;
    }
}
