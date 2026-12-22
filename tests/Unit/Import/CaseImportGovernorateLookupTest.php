<?php

use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Services\Lookups\LookupMapCache;

function governorateLookups(array $governorates, array $funds = []): CaseImportLookups
{
    $cache = Mockery::mock(LookupMapCache::class);
    $cache->shouldReceive('governorates')->andReturn($governorates);
    $cache->shouldReceive('sectors')->andReturn([]);
    $cache->shouldReceive('regions')->andReturn([]);
    $repository = Mockery::mock(CaseStudyImportRepository::class);
    $repository->shouldReceive('lookupAliases')->andReturn([]);
    $repository->shouldReceive('activeBudgetSources')->andReturn(['funds' => $funds, 'governorates' => $governorates]);

    return new CaseImportLookups($cache, $repository);
}

it('finds a governorate written with «محافظة» before its name', function () {
    $lookups = governorateLookups([1 => 'السهل', 2 => 'وادي الندى']);

    expect($lookups->resolve('محافظة السهل', null, null)['governorate_id'])->toBe(1)
        ->and($lookups->resolve('السهل', null, null)['governorate_id'])->toBe(1)
        ->and($lookups->resolve('محافظه  السهل', null, null)['errors'])->toBe([]);
});

it('finds a two-word governorate written with or without its inner space', function () {
    $lookups = governorateLookups([1 => 'السهل', 2 => 'وادي الندى']);

    expect($lookups->resolve('محافظة واديالندى', null, null)['governorate_id'])->toBe(2)
        ->and($lookups->resolve('وادي الندى', null, null)['governorate_id'])->toBe(2);
});

it('still reports a governorate that is not in the registry', function () {
    $result = governorateLookups([1 => 'السهل'])->resolve('محافظة الجبل', null, null);

    expect($result['governorate_id'])->toBeNull()
        ->and($result['errors'])->toHaveKey('governorate');
});

it('reads «جهة الصرف» written as «محافظة X» as that governorate, and a fund by its name', function () {
    $lookups = governorateLookups([1 => 'السهل', 2 => 'وادي الندى'], [5 => 'بند التجربة']);

    expect($lookups->budgetSource('محافظة السهل'))->toBe(['budget_fund_id' => null, 'budget_governorate_id' => 1])
        ->and($lookups->budgetSource('محافظة وادي الندى'))->toBe(['budget_fund_id' => null, 'budget_governorate_id' => 2])
        ->and($lookups->budgetSource('بند التجربة'))->toBe(['budget_fund_id' => 5, 'budget_governorate_id' => null])
        ->and($lookups->budgetSource('محافظة الجبل'))->toBeNull();
});

it('keeps a bare «محافظة» as an unknown value', function () {
    expect(CaseImportLookups::governorateKey('محافظه'))->toBe('محافظه')
        ->and(governorateLookups([1 => 'السهل'])->budgetSource('محافظة'))->toBeNull();
});

it('does not guess when a fund name is also a governorate once «محافظة» is dropped', function () {
    $lookups = governorateLookups([1 => 'السهل'], [5 => 'محافظة السهل']);

    expect($lookups->budgetSource('محافظة السهل'))->toBeNull()
        ->and($lookups->budgetSource('السهل'))->toBe(['budget_fund_id' => null, 'budget_governorate_id' => 1]);
});
