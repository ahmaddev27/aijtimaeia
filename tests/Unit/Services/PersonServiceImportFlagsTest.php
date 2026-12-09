<?php

use App\Enums\ImportExclusionKind;
use App\Models\Person;
use App\Repositories\Contracts\ImportExclusionRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Persons\PersonAttributeNormalizer;
use App\Services\Persons\PersonDetailsService;
use App\Services\PersonService;

function flagPerson(): Person
{
    $person = (new Person)->forceFill(['id' => 7, 'deleted_at' => null, 'is_leadership' => 1, 'in_allowance_list' => 0]);
    $person->exists = true;

    return $person;
}

function flagService(ImportExclusionRepository $exclusions, array $changes): PersonService
{
    $people = Mockery::mock(PersonRepository::class);
    $people->shouldReceive('lockById')->with(7)->andReturn(flagPerson());
    $people->shouldReceive('update')->once()->andReturn(flagPerson());
    $audit = Mockery::mock(AuditLogger::class);
    $audit->shouldReceive('updated')->once();
    $normalizer = Mockery::mock(PersonAttributeNormalizer::class);
    $normalizer->shouldReceive('normalize')->andReturn($changes);

    return new PersonService($people, $audit, Mockery::mock(PersonDetailsService::class), $normalizer, $exclusions);
}

it('remembers a cleared import flag, so a re-import leaves it off', function () {
    $exclusions = Mockery::mock(ImportExclusionRepository::class);
    $exclusions->shouldReceive('remember')->once()->with(7, ImportExclusionKind::LeadershipFlag);
    $exclusions->shouldNotReceive('forget');

    flagService($exclusions, ['is_leadership' => 0])->update(flagPerson(), ['is_leadership' => false]);
});

it('forgets the memory when the flag is switched on again', function () {
    $exclusions = Mockery::mock(ImportExclusionRepository::class);
    $exclusions->shouldReceive('forget')->once()->with(7, ImportExclusionKind::AllowanceFlag);
    $exclusions->shouldNotReceive('remember');

    flagService($exclusions, ['in_allowance_list' => 1])->update(flagPerson(), ['in_allowance_list' => true]);
});
