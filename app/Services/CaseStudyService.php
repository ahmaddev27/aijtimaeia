<?php

namespace App\Services;

use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Enums\Permission;
use App\Enums\PersonSource;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\CaseStudies\CaseStudySenderService;
use App\Services\CaseStudies\FilledFieldGuard;
use App\Services\CaseStudies\NewCaseStudy;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Services\CaseStudies\StudyMonthGuard;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use App\Support\NationalId;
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
    /** Two saves may wait for each other on the month check and the number series; the loser runs once more. */
    private const DEADLOCK_ATTEMPTS = 2;

    public function __construct(
        private readonly PersonService $people,
        private readonly PersonRepository $persons,
        private readonly CaseStudyRepository $studies,
        private readonly OutgoingNumberService $numbers,
        private readonly PersonSnapshotBuilder $snapshots,
        private readonly FilledFieldGuard $guard,
        private readonly CaseStudySenderService $sender,
        private readonly StudyMonthGuard $months,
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

        return $this->create($input, fn (Person $person): Person => $this->apply(
            $person,
            $this->guard->submitted($input->person) + $this->guard->orphanedPlaces($person, $input->person),
        ));
    }

    /** @param  callable(Person): Person  $changePerson  applies the button's rule to a person who is already stored */
    private function create(NewCaseStudy $input, callable $changePerson): CaseStudy
    {
        return DB::transaction(function () use ($input, $changePerson): CaseStudy {
            $person = $this->personForSave($input, $changePerson);
            $moment = BusinessTime::momentOf($input->studyDate);
            $day = BusinessTime::fromUtc($moment)->toDateString();
            $this->months->assertFree((int) $person->getKey(), $day, 'study_date');

            $snapshot = $this->snapshots->build($person, $input->study['task_title'] ?? null, (array) $input->repeatOf?->getAttribute('person_snapshot'));
            $number = $this->numbers->next($moment);

            $study = $this->studies->insert([
                ...$input->study,
                ...$this->sender->resolve($input->study, $input->repeatOf),
                'person_id' => $person->getKey(),
                'outgoing_number' => $number->number,
                'outgoing_year' => $number->year,
                'letter_date' => $day,
                'person_snapshot' => $snapshot,
                'governorate_id' => $person->governorate_id,
                'status' => CaseStudyStatus::Pending->value,
                'created_by' => auth()->id(),
                // The study's own day; `updated_at` and the audit entry keep the real time.
                'created_at' => $moment,
            ]);

            $this->recordCreated($study, $input->repeatOf === null ? [] : ['repeats_case_study_id' => $input->repeatOf->getKey()]);
            DataVersion::bumpAfterCommit();

            return $study;
        }, self::DEADLOCK_ATTEMPTS);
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
     * PersonService::create() refuses an invalid id, so the raw id and its status go in as stored columns of the same
     * create, and the one created audit entry holds them.
     *
     * @param  array<string, mixed>  $fields
     */
    private function createManualPerson(array $fields): Person
    {
        $this->assertAllowed(Permission::PersonsCreate, 'create_person_forbidden');

        return $this->people->createFromEntry($this->guard->submitted($fields), NationalId::inspect($fields['national_id'] ?? null), ['source' => PersonSource::Social->value]);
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

    /**
     * The created audit entry of a study; the Excel import writes the same entry for each of its studies.
     *
     * @param  array<string, mixed>  $extra  more attributes of the entry (the internal id of the study a repeat copies)
     */
    public function recordCreated(CaseStudy $study, array $extra = []): void
    {
        $this->audit->created(AuditLogName::CaseStudy, $study, $this->auditedAttributes($study) + $extra);
    }

    /**
     * The created entries of many studies in one insert (a letter makes up to 100 at once).
     *
     * @param  iterable<CaseStudy>  $studies
     */
    public function recordCreatedMany(iterable $studies): void
    {
        $entries = [];
        foreach ($studies as $study) {
            $entries[] = [$study, $this->auditedAttributes($study)];
        }

        $this->audit->createdMany(AuditLogName::CaseStudy, $entries);
    }

    /** @return array<string, mixed> the columns the audit entry records (the snapshot is never audited) */
    private function auditedAttributes(CaseStudy $study): array
    {
        return Arr::only($study->getAttributes(), [
            'person_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'family_size', 'housing_type',
            'rent_amount', 'rent_currency', 'proposed_amount', 'proposed_currency', 'status', 'sender_type', 'sender_name',
        ]);
    }
}
