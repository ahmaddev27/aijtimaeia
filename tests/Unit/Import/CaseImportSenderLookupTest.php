<?php

use App\Enums\CaseStudySenderType;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Services\Lookups\LookupMapCache;

function senderLookups(array $active): CaseImportLookups
{
    $cache = Mockery::mock(LookupMapCache::class);
    $cache->shouldReceive('activeCommittees')->andReturn($active);

    return new CaseImportLookups($cache, Mockery::mock(CaseStudyImportRepository::class));
}

it('links the name of an active committee after normalisation and keeps its printed name', function () {
    $sender = senderLookups([7 => 'لجنة أبو التجربة'])->sender('لجنه  ابو التجربة');

    expect($sender)->toBe(['sender_type' => CaseStudySenderType::Committee->value, 'sender_committee_id' => 7, 'sender_name' => 'لجنة أبو التجربة']);
});

it('keeps any other text as an other sender', function () {
    $sender = senderLookups([7 => 'لجنة أبو التجربة'])->sender('جهة حرة');

    expect($sender)->toBe(['sender_type' => CaseStudySenderType::Other->value, 'sender_committee_id' => null, 'sender_name' => 'جهة حرة']);
});

it('does not guess when two active committees have the same normalised name', function () {
    $lookups = senderLookups([1 => 'لجنة التوأم', 2 => 'لجنه التوأم']);

    expect($lookups->sender('لجنة التوأم'))->toBeNull()
        ->and($lookups->sender('جهة أخرى'))->not->toBeNull();
});
