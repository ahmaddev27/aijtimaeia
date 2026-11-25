<?php

namespace App\Services;

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\IdStatus;
use App\Enums\Permission;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\CaseStudies\LetterPartiesProvider;
use App\Services\CaseStudies\NewCaseStudy;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use App\Support\NationalId;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a case study (FR-CS-05 to FR-CS-07). Everything runs in one transaction, in this order: the person is
 * created (manual entry) or updated, the snapshot is built from the person as it is then, the outgoing number is
 * reserved as the last step before the insert (so the row lock is short), the study is inserted and audited.
 * Nothing is queued; the data-version bump waits for the commit.
 */
class CaseStudyService
{
    public function __construct(
        private readonly PersonService $people,
        private readonly PersonRepository $persons,
        private readonly CaseStudyRepository $studies,
        private readonly OutgoingNumberService $numbers,
        private readonly PersonSnapshotBuilder $snapshots,
        private readonly FilledFieldGuard $guard,
        private readonly LetterPartiesProvider $parties,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The first button: fields that already have a value are locked, empty ones are saved into the person.
     *
     * @throws ValidationException 422 when a locked field is changed
     */
    public function createWithFilledBlanks(NewCaseStudy $input): CaseStudy
    {
        return $this->create($input, fn (Person $person): Person => $this->apply($person, $this->guard->blanksToFill($person, $input->person)));
    }

    /**
     * The second button: every field of the person is updated, which needs persons.update.
     *
     * @throws ValidationException 422 for a person who is not in the registry yet
     */
    public function createWithPersonUpdate(NewCaseStudy $input): CaseStudy
    {
        $this->assertAllowed(Permission::PersonsUpdate, 'update_forbidden');
        $input->personId === null && throw ValidationException::withMessages(['person_id' => __('case_study_create.errors.person_required')]);

        return $this->create($input, fn (Person $person): Person => $this->apply($person, $this->guard->submitted($input->person)));
    }

    /** @param  callable(Person): Person  $changePerson  applies the button's rule to a person who is already stored */
    private function create(NewCaseStudy $input, callable $changePerson): CaseStudy
    {
        return DB::transaction(function () use ($input, $changePerson): CaseStudy {
            $person = $this->personForSave($input, $changePerson);
            $moment = CarbonImmutable::now();
            $snapshot = $this->snapshots->build($person, $input->study['task_title'] ?? null);
            $number = $this->numbers->next($moment);

            $study = $this->studies->insert([
                ...$input->study,
                'person_id' => $person->getKey(),
                'outgoing_number' => $number->number,
                'outgoing_year' => $number->year,
                'letter_date' => BusinessTime::fromUtc($moment)->toDateString(),
                'recipient_name' => $this->parties->recipientName(),
                'recipient_title' => $this->parties->recipientTitle(),
                'signatory_name' => $this->parties->signatoryName(),
                'person_snapshot' => $snapshot,
                'governorate_id' => $person->governorate_id,
                'status' => CaseStudyStatus::Pending->value,
                'created_by' => auth()->id(),
            ]);

            $this->audit->created(AuditLogName::CaseStudy, $study, $this->auditedAttributes($study));
            DataVersion::bumpAfterCommit();

            return $study;
        });
    }

    /** @param  callable(Person): Person  $changePerson */
    private function personForSave(NewCaseStudy $input, callable $changePerson): Person
    {
        return $this->withPersonErrorKeys(function () use ($input, $changePerson): Person {
            if ($input->personId === null) {
                return $this->createManualPerson($input->person);
            }

            return $changePerson($this->lockedLivePerson($input->personId));
        });
    }

    /** @param  array<string, mixed>  $changes */
    private function apply(Person $person, array $changes): Person
    {
        return $changes === [] ? $person : $this->people->update($person, $changes);
    }

    private function lockedLivePerson(int $personId): Person
    {
        $person = $this->persons->lockById($personId);

        return $person->trashed()
            ? throw ValidationException::withMessages(['person_id' => __('case_study_create.errors.person_deleted')])
            : $person;
    }

    /**
     * A person typed by hand is saved with every field they were given. An id that is missing or does not pass the
     * checks is allowed (SRS assumption 32): the person is stored with the id as typed and its computed status.
     * An invalid id is stored by a second update (create() refuses it), so the audit shows a created and an updated entry.
     *
     * @param  array<string, mixed>  $fields
     */
    private function createManualPerson(array $fields): Person
    {
        $this->assertAllowed(Permission::PersonsCreate, 'create_person_forbidden');
        // PersonService::create() refuses an invalid id, so a bad or missing-checksum id is stored raw through the repository.

        $id = NationalId::inspect($fields['national_id'] ?? null);
        $person = $this->people->create([
            ...$this->guard->submitted($fields),
            ...($id->status === IdStatus::Valid ? ['national_id' => $id->normalized] : []),
        ]);

        return $id->status === IdStatus::Valid || $id->status === IdStatus::Missing
            ? $person
            : $this->persons->update($person, ['national_id_raw' => $id->raw, 'id_status' => $id->status->value]);
    }

    /** The person service names the column; the form names it `person.<column>`. */
    private function withPersonErrorKeys(callable $work): Person
    {
        try {
            return $work();
        } catch (ValidationException $e) {
            $keys = array_map(fn (string $key): string => str_starts_with($key, 'person') || $key === 'person_id' ? $key : "person.{$key}", array_keys($e->errors()));

            throw ValidationException::withMessages(array_combine($keys, array_values($e->errors())));
        }
    }

    private function assertAllowed(Permission $permission, string $message): void
    {
        auth()->user()?->can($permission->value) || throw new AuthorizationException(__('case_study_create.errors.'.$message));
    }

    /** @return array<string, mixed> the columns the audit entry records (the snapshot is never audited) */
    private function auditedAttributes(CaseStudy $study): array
    {
        return Arr::only($study->getAttributes(), [
            'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'family_size', 'housing_type',
            'rent_amount', 'rent_currency', 'amount', 'currency', 'status',
        ]);
    }
}
