<?php

namespace App\Services\ExternalCases;

use App\Enums\AuditLogName;
use App\Enums\Permission;
use App\Models\ExternalPerson;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Repositories\Contracts\ExternalPersonRepository;
use App\Services\Audit\AuditLogger;
use App\Support\ArabicNormalizer;
use App\Support\GovernorateAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Creates the external person of a new request, or updates the one who already exists. It runs inside the
 * request's transaction: the person row is locked first, a trashed person is restored (the unique index covers
 * deleted rows, so a second insert would throw), and the structure registry is checked on the server so the
 * form's block cannot be bypassed.
 */
class ExternalPersonUpsertService
{
    public function __construct(
        private readonly ExternalPersonRepository $persons,
        private readonly ExternalCaseRepository $cases,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws ValidationException */
    public function upsert(NewExternalCase $input, User $user): ExternalPerson
    {
        $this->assertNotInStructure($input->nationalId);
        $this->assertGovernorateAllowed($user, (int) $input->person['governorate_id'], 'person.governorate_id');

        $person = $this->persons->lockByNationalId($input->nationalId);

        return $person === null ? $this->createOrJoinRace($input, $user) : $this->update($person, $input, $user);
    }

    /**
     * The lookup above found nobody, but a simultaneous request may insert the same id first; the unique index then
     * rejects this insert. The row is read again under its lock once and updated, as if it had existed all along.
     */
    private function createOrJoinRace(NewExternalCase $input, User $user): ExternalPerson
    {
        try {
            return $this->create($input, $user);
        } catch (UniqueConstraintViolationException $e) {
            str_contains($e->getMessage(), 'uq_external_persons_national_id') || throw $e;

            $winner = $this->persons->lockByNationalId($input->nationalId) ?? throw $e;

            return $this->update($winner, $input, $user);
        }
    }

    private function assertNotInStructure(string $nationalId): void
    {
        $this->persons->existsInStructure($nationalId)
            && throw ValidationException::withMessages(['national_id' => __('external_cases.errors.structure')]);
    }

    private function assertGovernorateAllowed(User $user, int $governorateId, string $key): void
    {
        GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, $governorateId)
            || throw ValidationException::withMessages([$key => __('external_cases.errors.governorate_forbidden')]);
    }

    private function create(NewExternalCase $input, User $user): ExternalPerson
    {
        $person = $this->persons->create([
            ...$this->columns($input),
            'national_id' => $input->nationalId,
            'id_status' => $input->idStatus->value,
            'created_by' => $user->getKey(),
        ]);

        $this->audit->created(AuditLogName::ExternalCase, $person, ['governorate_id' => $person->governorate_id]);

        return $person;
    }

    private function update(ExternalPerson $person, NewExternalCase $input, User $user): ExternalPerson
    {
        // A scoped user may not touch, or learn from the error text, a person who belongs to another governorate.
        GovernorateAccess::permits($user, Permission::ExternalCasesAllGovernorates, (int) $person->governorate_id)
            || throw ValidationException::withMessages(['national_id' => __('external_cases.errors.person_other_governorate')]);

        $this->assertGovernorateUnchanged($person, $input);
        $person->trashed() && $this->persons->restore($person);
        $person->fill([...$this->columns($input), 'updated_by' => $user->getKey()]);
        $new = array_diff_key($person->getDirty(), ['updated_by' => true, 'updated_at' => true]);
        $old = array_intersect_key($person->getRawOriginal(), $new);

        $this->persons->update($person, []);
        $this->audit->updated(AuditLogName::ExternalCase, $person, $old, $new);

        return $person;
    }

    /** A person with requests keeps their governorate, so a request's scope and its letter never disagree. */
    private function assertGovernorateUnchanged(ExternalPerson $person, NewExternalCase $input): void
    {
        (int) $person->governorate_id === (int) $input->person['governorate_id']
            || ! $this->cases->existsForPerson((int) $person->getKey())
            || throw ValidationException::withMessages(['person.governorate_id' => __('external_cases.errors.person_governorate_locked')]);
    }

    /** @return array<string, mixed> */
    private function columns(NewExternalCase $input): array
    {
        $person = $input->person;

        return [
            ...array_intersect_key($person, array_flip(ExternalCaseFieldRules::PERSON_FIELDS)),
            'search_name' => ArabicNormalizer::forSearch((string) $person['full_name']),
        ];
    }
}
