<?php

use App\Enums\AuditLogName;
use App\Enums\ImportExclusionKind;
use App\Enums\RoleSource;
use App\Models\Person;
use App\Models\PersonRole;
use App\Repositories\Contracts\ImportExclusionRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Repositories\Contracts\PersonRoleRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Lookups\LookupMapCache;
use App\Services\Persons\PersonRoleService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

function lockedPerson(bool $deleted = false): Person
{
    $person = (new Person)->forceFill(['id' => 7, 'deleted_at' => $deleted ? now() : null]);
    $person->exists = true;

    return $person;
}

function roleService(?Person $person, ?PersonRoleRepository $roles = null, ?AuditLogger $audit = null, ?ImportExclusionRepository $exclusions = null): PersonRoleService
{
    $people = Mockery::mock(PersonRepository::class);
    $people->shouldReceive('lockById')->with(7)->andReturn($person ?? lockedPerson());

    $lookups = Mockery::mock(LookupMapCache::class);
    $lookups->shouldReceive('activeCommittees')->andReturn([3 => 'لجنة اختبار']);

    return new PersonRoleService($people, $roles ?? Mockery::mock(PersonRoleRepository::class), $audit ?? Mockery::mock(AuditLogger::class), $lookups, $exclusions ?? Mockery::mock(ImportExclusionRepository::class));
}

it('stores a manual role with the title cleaned and normalised, then audits what it stored', function () {
    $roles = Mockery::mock(PersonRoleRepository::class);
    $roles->shouldReceive('exists')->once()->with(7, RoleSource::Manual, 'امين سر', 3)->andReturnFalse();
    $roles->shouldReceive('create')->once()
        ->withArgs(fn (array $row) => $row['person_id'] === 7 && $row['source'] === RoleSource::Manual && $row['title'] === 'أمين سر' && $row['title_normalized'] === 'امين سر' && $row['committee_id'] === 3)
        ->andReturn((new PersonRole)->forceFill(['title' => 'أمين سر', 'source' => RoleSource::Manual, 'committee_id' => 3]));
    $audit = Mockery::mock(AuditLogger::class);
    $audit->shouldReceive('related')->once()->withArgs(fn ($log, $subject, array $old, array $new) => $log === AuditLogName::Person
        && $old === [] && $new === ['role_title' => 'أمين سر', 'role_source' => 'manual', 'role_committee_id' => 3]);

    roleService(null, $roles, $audit)->add(7, '  أمين   سر ', 3);
});

it('refuses a blank title without touching the repository', function () {
    expect(fn () => roleService(null)->add(7, "  \t ", null))->toThrow(ValidationException::class);
});

it('refuses an inactive or unknown committee under committee_id before it writes anything', function (int $committeeId) {
    $roles = Mockery::mock(PersonRoleRepository::class);
    $roles->shouldNotReceive('exists');
    $roles->shouldNotReceive('create');

    try {
        roleService(null, $roles)->add(7, 'أمين سر', $committeeId);
        $this->fail('a committee that is not active must be refused');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['committee_id' => [__('persons.roles.committee_missing')]]);
    }
})->with([[4], [999]]);

it('refuses a duplicate role before it writes anything', function () {
    $roles = Mockery::mock(PersonRoleRepository::class);
    $roles->shouldReceive('exists')->once()->andReturnTrue();
    $roles->shouldNotReceive('create');

    expect(fn () => roleService(null, $roles)->add(7, 'أمين سر', null))->toThrow(ValidationException::class);
});

it('does not add a role to a deleted person', function () {
    expect(fn () => roleService(lockedPerson(deleted: true))->add(7, 'أمين سر', null))->toThrow(ModelNotFoundException::class);
});

it('removes a role of the person and audits its old values', function () {
    $role = (new PersonRole)->forceFill(['title' => 'عضو', 'title_normalized' => 'عضو', 'source' => RoleSource::Leadership, 'committee_id' => 4, 'org_task_id' => null]);
    $roles = Mockery::mock(PersonRoleRepository::class);
    $roles->shouldReceive('findOfPerson')->once()->with(7, 9)->andReturn($role);
    $roles->shouldReceive('delete')->once()->with($role);
    $audit = Mockery::mock(AuditLogger::class);
    $audit->shouldReceive('related')->once()->withArgs(fn ($log, $subject, array $old, array $new) => $new === []
        && $old === ['role_title' => 'عضو', 'role_source' => 'leadership', 'role_committee_id' => 4]);

    $exclusions = Mockery::mock(ImportExclusionRepository::class);
    $exclusions->shouldReceive('remember')->once()->with(7, ImportExclusionKind::Role, RoleSource::Leadership, Mockery::any(), 4);

    roleService(null, $roles, $audit, $exclusions)->remove(7, 9);
});

it('does not remember the removal of a manual role', function () {
    $role = (new PersonRole)->forceFill(['title' => 'عضو', 'source' => RoleSource::Manual, 'committee_id' => null, 'org_task_id' => null]);
    $roles = Mockery::mock(PersonRoleRepository::class);
    $roles->shouldReceive('findOfPerson')->once()->andReturn($role);
    $roles->shouldReceive('delete')->once();
    $audit = Mockery::mock(AuditLogger::class);
    $audit->shouldReceive('related')->once();
    $exclusions = Mockery::mock(ImportExclusionRepository::class);
    $exclusions->shouldNotReceive('remember');

    roleService(null, $roles, $audit, $exclusions)->remove(7, 9);
});

it('answers not found for a role that is not the person\'s', function () {
    $roles = Mockery::mock(PersonRoleRepository::class);
    $roles->shouldReceive('findOfPerson')->once()->with(7, 9)->andReturnNull();
    $roles->shouldNotReceive('delete');

    expect(fn () => roleService(null, $roles)->remove(7, 9))->toThrow(ModelNotFoundException::class);
});
