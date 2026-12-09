<?php

namespace App\Services\Persons;

use App\Enums\AuditLogName;
use App\Enums\ImportExclusionKind;
use App\Enums\RoleSource;
use App\Models\Person;
use App\Models\PersonRole;
use App\Repositories\Contracts\ImportExclusionRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Repositories\Contracts\PersonRoleRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Import\RoleBuilder;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds and removes the organisational roles of a person by hand. Each write locks the person, writes the role and
 * its audit entry in one transaction, and bumps the data version after the commit so the committee filter follows.
 * A pending case study's snapshot holds no roles, so it is not rebuilt here.
 */
class PersonRoleService
{
    public function __construct(
        private readonly PersonRepository $persons,
        private readonly PersonRoleRepository $roles,
        private readonly AuditLogger $audit,
        private readonly LookupMapCache $lookups,
        private readonly ImportExclusionRepository $exclusions,
    ) {}

    /**
     * @throws ValidationException with the Arabic message under `title` when the title is blank or the role exists
     * @throws ModelNotFoundException when the person is gone
     */
    public function add(int $personId, string $title, ?int $committeeId): PersonRole
    {
        return DB::transaction(function () use ($personId, $title, $committeeId): PersonRole {
            $person = $this->lockedLive($personId);
            $text = $this->cleanTitle($title);
            $this->assertCommitteeActive($committeeId);
            $normalized = RoleBuilder::normalizeTitle($text);

            $this->roles->exists($person->getKey(), RoleSource::Manual, $normalized, $committeeId)
                && throw $this->duplicate();

            $role = $this->createRole($person, $text, $normalized, $committeeId);
            $this->audit->related(AuditLogName::Person, $person, [], $this->auditValues($role));
            DataVersion::bumpAfterCommit();

            return $role;
        });
    }

    /**
     * Removes any role of the person, imported or manual: people leave committees.
     *
     * @throws ModelNotFoundException when the person or the role is gone
     */
    public function remove(int $personId, int $roleId): void
    {
        DB::transaction(function () use ($personId, $roleId): void {
            $person = $this->lockedLive($personId);
            $role = $this->roles->findOfPerson($person->getKey(), $roleId)
                ?? throw (new ModelNotFoundException)->setModel(PersonRole::class, [$roleId]);

            $this->roles->delete($role);
            $this->rememberRemoval($person, $role);
            $this->audit->related(AuditLogName::Person, $person, $this->auditValues($role), []);
            DataVersion::bumpAfterCommit();
        });
    }

    /** An imported role the user removed stays removed when `persons:import` runs again (#198); a manual one is not imported. */
    private function rememberRemoval(Person $person, PersonRole $role): void
    {
        $role->source === RoleSource::Manual || $this->exclusions->remember(
            $person->getKey(), ImportExclusionKind::Role, $role->source, $role->title_normalized, $role->committee_id,
        );
    }

    private function createRole(Person $person, string $title, string $normalized, ?int $committeeId): PersonRole
    {
        try {
            return $this->roles->create([
                'person_id' => $person->getKey(),
                'source' => RoleSource::Manual,
                'title' => $title,
                'title_normalized' => $normalized,
                'committee_id' => $committeeId,
            ]);
        } catch (UniqueConstraintViolationException) {
            // The person row is locked, so this only guards a writer that skipped the lock.
            throw $this->duplicate();
        }
    }

    private function cleanTitle(string $title): string
    {
        $text = ArabicNormalizer::forDisplay($title);

        return match (true) {
            $text === '' => throw ValidationException::withMessages(['title' => __('persons.roles.title_required')]),
            mb_strlen($text) > RoleBuilder::TITLE_LIMIT => throw ValidationException::withMessages(['title' => __('persons.roles.title_too_long')]),
            default => $text,
        };
    }

    /** The request checks this too; the service does not rely on its caller. */
    private function assertCommitteeActive(?int $committeeId): void
    {
        $committeeId === null || isset($this->lookups->activeCommittees()[$committeeId])
            || throw ValidationException::withMessages(['committee_id' => __('persons.roles.committee_missing')]);
    }

    private function duplicate(): ValidationException
    {
        return ValidationException::withMessages(['title' => __('persons.roles.duplicate')]);
    }

    /** @throws ModelNotFoundException when the person was soft-deleted or does not exist */
    private function lockedLive(int $personId): Person
    {
        $person = $this->persons->lockById($personId);

        return $person->trashed() ? throw (new ModelNotFoundException)->setModel(Person::class, [$personId]) : $person;
    }

    /** @return array<string, mixed> the role's fields under the labelled keys the person history reads */
    private function auditValues(PersonRole $role): array
    {
        return array_filter([
            'role_title' => $role->title,
            'role_source' => $role->source->value,
            'role_committee_id' => $role->committee_id,
            'role_org_task_id' => $role->org_task_id,
        ], fn (mixed $value): bool => $value !== null && $value !== '');
    }
}
