<?php

namespace App\Services\Governorate\Cases;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MemberRequestSource;
use App\Enums\PersonSource;
use App\Models\MemberRequest;
use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\PersonService;
use App\Support\NationalId;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds one case by national id (#263). The person is read from the registry, inside the governorate of the account,
 * and the case is saved accepted with no ticket and no review step. An id nobody in the registry holds is added to
 * that governorate with the typed data, in the same save. A person is kept once: what the account changed in the data
 * of someone the registry holds is written to that record (owner, 2027-01-02), except the name and the id. The audit
 * entry of the case holds internal ids only.
 */
class GovernorateCaseService
{
    private const OUTSIDE_REQUIRED = ['full_name', 'gender', 'marital_status'];

    private const OUTSIDE_FIELDS = [...self::OUTSIDE_REQUIRED, 'birth_date', 'address', 'phone_primary'];

    /** What the account may correct for a person of its governorate. The name and the id stay with the committee. */
    private const CORRECTABLE = ['gender', 'marital_status', 'birth_date', 'address', 'phone_primary'];

    public function __construct(
        private readonly GovernorateCasePeople $people,
        private readonly GovernorateCaseAttributes $attributes,
        private readonly GovernorateCaseLock $lock,
        private readonly MemberRequestRepository $requests,
        private readonly PersonService $persons,
        private readonly FilledFieldGuard $fields,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input  national_id, the person's fields the registry lacks, and the case fields
     *
     * @throws ValidationException the id is not addable, the person lacks a field the form did not give, or another add is running
     */
    public function add(User $account, array $input): MemberRequest
    {
        $governorateId = $account->portalGovernorateId();

        return $this->lock->run($governorateId, 'national_id', fn (): MemberRequest => DB::transaction(
            fn (): MemberRequest => $this->save($account, $governorateId, $input),
        ));
    }

    /** @param  array<string, mixed>  $input */
    private function save(User $account, int $governorateId, array $input): MemberRequest
    {
        $known = $this->people->find($governorateId, (string) ($input['national_id'] ?? ''));
        $person = $known ?? $this->addOutsidePerson($governorateId, $input);
        $this->assertNothingMissing($this->attributes->missing($person, $input), 'required_person_blank');
        $known === null || $person = $this->correct($known, Arr::only($input, self::CORRECTABLE));

        $request = $this->requests->create($this->attributes->row($person, $input, $input, $governorateId, (int) $account->getKey(), MemberRequestSource::Manual));
        $this->audit->event(AuditLogName::Intake, AuditEvent::Created, $request, [
            'person_id' => $request->person_id, 'governorate_id' => $governorateId, 'source' => MemberRequestSource::Manual->value,
        ]);

        return $request;
    }

    /** @param  array<string, mixed>  $input */
    private function addOutsidePerson(int $governorateId, array $input): Person
    {
        $missing = array_filter(self::OUTSIDE_REQUIRED, fn (string $field): bool => blank($input[$field] ?? null));
        $this->assertNothingMissing(array_values($missing), 'required_outside_person');

        return $this->persons->createFromEntry(
            [...Arr::only($input, self::OUTSIDE_FIELDS), 'governorate_id' => $governorateId],
            NationalId::inspect($input['national_id']),
            ['source' => PersonSource::Social->value],
        );
    }

    /** @param  array<string, mixed>  $typed  an empty value never clears a field */
    private function correct(Person $person, array $typed): Person
    {
        $changes = $this->fields->compare($person, $typed)['blanks'] + $this->fields->overwrites($person, $typed);

        return $changes === [] ? $person : $this->persons->update($person, $changes);
    }

    /** @param  list<string>  $missing */
    private function assertNothingMissing(array $missing, string $error): void
    {
        if ($missing !== []) {
            throw ValidationException::withMessages(array_fill_keys($missing, (string) __('governorate_cases.errors.'.$error)));
        }
    }
}
