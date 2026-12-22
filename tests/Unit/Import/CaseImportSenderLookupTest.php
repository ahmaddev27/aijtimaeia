<?php

use App\Enums\CaseStudySenderType;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Services\Lookups\LookupMapCache;

function senderLookups(array $active, array $governorates = []): CaseImportLookups
{
    $cache = Mockery::mock(LookupMapCache::class);
    $cache->shouldReceive('activeCommittees')->andReturn($active);
    $cache->shouldReceive('governorates')->andReturn($governorates);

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

it('keeps a governorate written as the sender under the registry name, with or without «محافظة» and spaces', function () {
    $lookups = senderLookups([7 => 'لجنة أبو التجربة'], [3 => 'السهل', 4 => 'وادي الندى']);
    $other = fn (string $name): array => ['sender_type' => CaseStudySenderType::Other->value, 'sender_committee_id' => null, 'sender_name' => $name];

    expect($lookups->sender('محافظة السهل'))->toBe($other('السهل'))
        ->and($lookups->sender('محافظه  وادي الندى'))->toBe($other('وادي الندى'))
        ->and($lookups->sender('محافظة واديالندى'))->toBe($other('وادي الندى'))
        ->and($lookups->sender('وادي الندى'))->toBe($other('وادي الندى'))
        ->and($lookups->sender('محافظة الغيمة'))->toBe($other('محافظة الغيمة'));
});

it('prefers an active committee over a governorate of the same name', function () {
    $sender = senderLookups([7 => 'السهل'], [3 => 'السهل'])->sender('السهل');

    expect($sender['sender_type'])->toBe(CaseStudySenderType::Committee->value)
        ->and($sender['sender_committee_id'])->toBe(7);
});

it('tells a governorate sender apart from a committee and from another text for the check', function () {
    $lookups = senderLookups([7 => 'لجنة أبو التجربة'], [3 => 'السهل']);

    expect($lookups->senderKind($lookups->sender('محافظة السهل')))->toBe('governorate')
        ->and($lookups->senderKind($lookups->sender('لجنة ابو التجربة')))->toBe('committee')
        ->and($lookups->senderKind($lookups->sender('جهة حرة')))->toBe('other');
});
