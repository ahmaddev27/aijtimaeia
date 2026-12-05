<?php

use App\Models\Person;
use App\Repositories\Contracts\DataCopyRepository;
use App\Services\Export\Definitions\DataCopyExport;
use App\Services\Export\ExportCriteria;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\DataCopyFixtures;

uses(RefreshDatabase::class);

beforeEach(fn () => app(LookupMapCache::class)->forgetAll());

it('lists the seven sheets in order, every row as wide as its heading', function () {
    DataCopyFixtures::seedRegistry();

    $sheets = app(DataCopyExport::class)->sheets(new ExportCriteria);

    expect(array_map(fn ($sheet) => $sheet->key, $sheets))->toBe(['persons', 'person_roles', 'governorates', 'sectors', 'regions', 'org_tasks', 'committees']);
    foreach ($sheets as $sheet) {
        expect($sheet->columns)->toHaveCount(count($sheet->columnKeys))
            ->and(mb_strlen($sheet->name))->toBeLessThanOrEqual(31);
        foreach ($sheet->rows as $row) {
            expect($row)->toHaveCount(count($sheet->columns));
        }
    }
});

it('reads people and roles in keyset batches, one query per batch and none per row', function () {
    DataCopyFixtures::seedRegistry();
    $sheets = app(DataCopyExport::class)->sheets(new ExportCriteria);
    $maps = app(LookupMapCache::class);
    [$maps->governorates(), $maps->sectors(), $maps->regions(), $maps->orgTasks(), $maps->committees()];
    DB::flushQueryLog();
    DB::enableQueryLog();

    foreach ([$sheets[0], $sheets[1]] as $sheet) {
        iterator_to_array($sheet->rows, false);
    }

    // One batch of people, one of roles: the batch holds fewer rows than the limit, so no further read.
    expect(DB::getQueryLog())->toHaveCount(2);
});

it('asks for the next batch after the last id it has seen', function () {
    $batch = Person::factory()->count(DataCopyExport::BATCH_SIZE)->make()->each(fn (Person $person, int $index) => $person->id = $index + 1)->all();
    $repository = Mockery::mock(DataCopyRepository::class);
    $repository->shouldReceive('personBatch')->with(0, DataCopyExport::BATCH_SIZE)->once()->andReturn($batch);
    $repository->shouldReceive('personBatch')->with(DataCopyExport::BATCH_SIZE, DataCopyExport::BATCH_SIZE)->once()->andReturn([]);
    $export = new DataCopyExport($repository, app(LookupMapCache::class));

    expect(iterator_count($export->rows(new ExportCriteria)))->toBe(DataCopyExport::BATCH_SIZE);
});

it('keeps a deactivated lookup row and says so', function () {
    DataCopyFixtures::seedRegistry();

    $committees = app(DataCopyExport::class)->sheets(new ExportCriteria)[6];

    expect(iterator_to_array($committees->rows, false)[0][1])->toBe('غير مفعّل');
});

it('counts the sheets for the audit entry', function () {
    expect(app(DataCopyExport::class)->auditDetails(['persons' => 5, 'person_roles' => 7, 'regions' => 2]))
        ->toBe(['type' => 'data_copy', 'format' => 'xlsx', 'persons' => 5, 'person_roles' => 7]);
});
