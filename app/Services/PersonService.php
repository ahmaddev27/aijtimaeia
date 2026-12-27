<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\IdStatus;
use App\Enums\ImportExclusionKind;
use App\Enums\PersonSource;
use App\Exceptions\DeletedPersonExistsException;
use App\Models\Person;
use App\Repositories\Contracts\ImportExclusionRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Persons\PersonAttributeNormalizer;
use App\Services\Persons\PersonDetailsService;
use App\Support\DataVersion;
use App\Support\NationalIdResult;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes to a person: add, edit, soft-delete, restore. Each write opens (or joins) a transaction that holds the
 * person and its audit entry, and bumps the data version after the commit. Nothing is queued.
 */
class PersonService
{
    /** The flags the import only ever turns on: a user clearing one is remembered, so a re-import leaves it off (#198). */
    private const IMPORT_FLAGS = [
        'is_leadership' => ImportExclusionKind::LeadershipFlag,
        'in_allowance_list' => ImportExclusionKind::AllowanceFlag,
    ];

    public function __construct(
        private readonly PersonRepository $persons,
        private readonly AuditLogger $audit,
        private readonly PersonDetailsService $detailsPage,
        private readonly PersonAttributeNormalizer $normalizer,
        private readonly ImportExclusionRepository $exclusions,
    ) {}

    /**
     * What the details page shows at once (M4-04); the deferred tabs are read through PersonDetailsService.
     *
     * @return array{person: array<string, mixed>, roles: list<array<string, mixed>>}|null null when the person does not exist
     */
    public function details(int $personId): ?array
    {
        return $this->detailsPage->details($personId);
    }

    /** The person to edit or delete: soft-deleted people are not found. */
    public function find(int $id): Person
    {
        return $this->persons->findActive($id) ?? throw (new ModelNotFoundException)->setModel(Person::class, [$id]);
    }

    /**
     * The stored values the edit form starts from (raw ids and enum values, not the labels the details page shows).
     *
     * @return array<string, mixed>
     */
    public function formValues(int $id): array
    {
        $person = $this->find($id);

        return [
            'id' => $person->getKey(),
            'full_name' => $person->full_name,
            'national_id' => $person->national_id,
            'gender' => $person->gender?->value,
            'birth_date' => $person->birth_date?->format('Y-m-d'),
            'marital_status' => $person->marital_status?->value,
            'address' => $person->address,
            'phone_primary' => $person->phone_primary,
            'phone_secondary' => $person->phone_secondary,
            'governorate_id' => $person->governorate_id,
            'sector_id' => $person->sector_id,
            'region_id' => $person->region_id,
            'org_task_id' => $person->org_task_id,
            'is_verified' => $person->is_verified,
            'is_leadership' => $person->is_leadership,
            'in_allowance_list' => $person->in_allowance_list,
        ];
    }

    /**
     * Adds a person by hand (source: manual).
     *
     * @param  array<string, mixed>  $attributes  column => value
     * @param  array<string, mixed>  $stored  columns stored as given and audited with the rest, past the normalizer (an id kept as typed)
     *
     * @throws ValidationException with the Arabic message under the offending column
     * @throws DeletedPersonExistsException when the national id belongs to a soft-deleted person
     */
    public function create(array $attributes, array $stored = []): Person
    {
        return $this->mapNationalIdRace(fn (): Person => DB::transaction(function () use ($attributes, $stored): Person {
            $values = $this->normalizer->normalize($attributes) + $stored;
            isset($values['full_name']) || throw ValidationException::withMessages(['full_name' => __('person_update.full_name_required')]);
            $this->assertHierarchy($values);

            $values += ['updated_by' => auth()->id()];
            $person = $this->persons->create($values + [
                'id_status' => IdStatus::Missing->value,
                'source' => PersonSource::Manual->value,
                'created_by' => auth()->id(),
            ]);
            $this->audit->created(AuditLogName::Person, $person, $values);
            DataVersion::bumpAfterCommit();

            return $person;
        }));
    }

    /**
     * Adds a person typed by hand together with the id as it was typed (SRS assumption 32): a valid id is stored as the
     * national id, a missing one is left out, and an id that fails the checks is kept raw with its computed status.
     * `create()` alone refuses an invalid id, so the raw id and its status go in as stored columns of the same create.
     *
     * @param  array<string, mixed>  $attributes  the person's fields, without the id
     * @param  array<string, mixed>  $stored  columns stored as given, as in create()
     *
     * @throws ValidationException with the Arabic message under the offending column
     * @throws DeletedPersonExistsException when the national id belongs to a soft-deleted person
     */
    public function createFromEntry(array $attributes, NationalIdResult $id, array $stored = []): Person
    {
        return match ($id->status) {
            IdStatus::Valid => $this->create([...$attributes, 'national_id' => $id->normalized], $stored),
            IdStatus::Missing => $this->create($attributes, $stored),
            default => $this->create($attributes, [...$stored, 'national_id_raw' => $id->raw, 'id_status' => $id->status->value]),
        };
    }

    /**
     * @param  array<string, mixed>  $attributes  column => new value, for the columns this service supports
     * @return Person the stored person; one audit entry holds the old and new value of each field that changed
     *
     * @throws ValidationException with the Arabic message under the offending column
     */
    public function update(Person $person, array $attributes): Person
    {
        return $this->mapNationalIdRace(fn (): Person => DB::transaction(function () use ($person, $attributes): Person {
            // The caller's copy may be stale: the diff, the checks and the audit's old values use the locked row.
            $person = $this->lockedLive($person);
            $changes = $this->normalizer->normalize($attributes, $person);
            array_intersect(PersonAttributeNormalizer::LOOKUP_COLUMNS, array_keys($changes)) === []
                || $this->assertHierarchy($changes + $person->getAttributes());

            $old = array_intersect_key($person->getAttributes(), $changes);
            $changes = array_filter($changes, fn (mixed $value, string $column): bool => (string) ($old[$column] ?? '') !== (string) $value, ARRAY_FILTER_USE_BOTH);

            if ($changes !== []) {
                $this->persons->update($person, $changes + ['updated_by' => auth()->id()]);
                $this->audit->updated(AuditLogName::Person, $person, array_intersect_key($old, $changes), $changes);
                $this->rememberFlagChanges($person, $changes);
                DataVersion::bumpAfterCommit();
            }

            return $person;
        }));
    }

    /** @param  array<string, mixed>  $changes  the columns that really changed */
    private function rememberFlagChanges(Person $person, array $changes): void
    {
        foreach (array_intersect_key(self::IMPORT_FLAGS, $changes) as $column => $kind) {
            $changes[$column]
                ? $this->exclusions->forget($person->getKey(), $kind)
                : $this->exclusions->remember($person->getKey(), $kind);
        }
    }

    /**
     * Soft-deletes the person.
     *
     * @throws ValidationException when the person has a live case study or a member request
     */
    public function delete(Person $person): void
    {
        DB::transaction(function () use ($person): void {
            $person = $this->persons->lockById($person->getKey());
            $this->assertDeletable($person);

            $this->persons->softDelete($person);
            $this->audit->deleted(AuditLogName::Person, $person);
            DataVersion::bumpAfterCommit();
        });
    }

    /**
     * Brings a soft-deleted person back.
     *
     * @throws ValidationException when the person is not deleted
     */
    public function restore(int $personId): Person
    {
        return DB::transaction(function () use ($personId): Person {
            $person = $this->persons->lockById($personId);
            $person->trashed() || throw ValidationException::withMessages(['person' => __('person_update.not_deleted')]);

            $this->persons->restore($person);
            $this->audit->event(AuditLogName::Person, AuditEvent::Restored, $person);
            DataVersion::bumpAfterCommit();

            return $person;
        });
    }

    /**
     * The free-id check reads before it writes, so two concurrent saves can both pass it; the unique index then
     * rejects the second, which is shown as the same Arabic message instead of a 500.
     *
     * @template T
     *
     * @param  callable(): T  $write
     * @return T
     */
    private function mapNationalIdRace(callable $write): mixed
    {
        try {
            return $write();
        } catch (UniqueConstraintViolationException $e) {
            str_contains($e->getMessage(), 'uq_persons_national_id') || throw $e;

            throw ValidationException::withMessages(['national_id' => __('person_update.national_id_taken')]);
        }
    }

    /** @throws ModelNotFoundException when the person was soft-deleted since the caller loaded them */
    private function lockedLive(Person $person): Person
    {
        $locked = $this->persons->lockById($person->getKey());

        return $locked->trashed() ? throw (new ModelNotFoundException)->setModel(Person::class, [$locked->getKey()]) : $locked;
    }

    /** A person with a live case study or a member request stays: letters and payments point at them. */
    private function assertDeletable(Person $person): void
    {
        $this->persons->hasLiveCaseStudy($person)
            && throw ValidationException::withMessages(['person' => __('person_update.delete_has_case_study')]);
        $this->persons->hasMemberRequest($person)
            && throw ValidationException::withMessages(['person' => __('person_update.delete_has_member_request')]);
    }

    /** @param  array<string, mixed>  $values */
    private function assertHierarchy(array $values): void
    {
        $consistent = $this->persons->hierarchyIsConsistent(
            $values['governorate_id'] ?? null, $values['sector_id'] ?? null, $values['region_id'] ?? null,
        );

        $consistent || throw ValidationException::withMessages(['governorate_id' => __('person_update.hierarchy_mismatch')]);
    }
}
