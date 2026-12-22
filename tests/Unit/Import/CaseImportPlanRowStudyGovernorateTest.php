<?php

use App\Enums\IdStatus;
use App\Enums\ImportChoice;
use App\Enums\ImportDiffKind;
use App\Models\Person;
use App\Services\Import\CaseStudies\CaseImportPlan;
use App\Services\Import\CaseStudies\CaseImportPlanRow;
use App\Services\Import\CaseStudies\CaseImportRow;
use App\Services\Import\Diff\ImportDiffRow;
use App\Support\NationalIdResult;

function sgRow(array $fields, ?int $fileGovernorateId, bool $useFile = true): CaseImportPlanRow
{
    $row = new CaseImportRow(2, new NationalIdResult(null, IdStatus::Valid, null), [], [], []);
    $diff = new ImportDiffRow(2, ImportDiffKind::Other, [ImportChoice::Ours, ImportChoice::File, ImportChoice::Skip], array_map(fn (string $field): array => ['field' => $field, 'label' => $field, 'ours' => 'a', 'file' => 'b'], $fields));
    $planned = new CaseImportPlanRow($row, new Person, ['governorate_id' => 5, 'sector_id' => 6, 'region_id' => 7, 'phone_primary' => '1'], $diff, $fileGovernorateId);

    return $useFile ? $planned->withFile() : $planned;
}

it('writes no place field to the person when the study alone takes the file governorate', function () {
    $writes = ['governorate_id' => 5, 'sector_id' => 6, 'region_id' => 7, 'phone_primary' => '1', 'full_name' => 'x'];

    expect(sgRow(['governorate_id'], 5)->withoutPlaceWhenStudyOnly($writes))->toBe(['phone_primary' => '1', 'full_name' => 'x']);
});

it('keeps every field when the file was not chosen or the place goes to the person', function () {
    $writes = ['governorate_id' => 5, 'phone_primary' => '1'];

    expect(sgRow(['governorate_id'], 5, useFile: false)->withoutPlaceWhenStudyOnly($writes))->toBe($writes)
        ->and(sgRow(['governorate_id'], null)->withoutPlaceWhenStudyOnly($writes))->toBe($writes);
});

it('counts a person as overwritten only when something other than the place is written', function () {
    expect(sgRow(['governorate_id'], 5)->overwritesPerson())->toBeFalse()
        ->and(sgRow(['governorate_id', 'full_name'], 5)->overwritesPerson())->toBeTrue()
        ->and(sgRow(['governorate_id'], null)->overwritesPerson())->toBeTrue()
        ->and(sgRow(['full_name'], null, useFile: false)->overwritesPerson())->toBeFalse();
});

it('does not count a study-only row in the overwritten people of a plan', function () {
    $plan = new CaseImportPlan([], [], [], [sgRow(['governorate_id'], 5), sgRow(['full_name'], null)]);

    expect($plan->overwrites())->toBe(1)->and($plan->studyGovernorateOverrides())->toBe(1);
});
