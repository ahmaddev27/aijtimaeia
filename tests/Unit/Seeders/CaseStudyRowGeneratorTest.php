<?php

use App\Models\Person;
use App\Services\CaseStudies\PersonSnapshotBuilder;
use App\Services\Lookups\LookupMapCache;
use Database\Seeders\Performance\CaseStudyRowGenerator;
use Database\Seeders\Performance\PersonSnapshotRow;
use Tests\Support\FakeNationalId;

function seededPersonRow(): array
{
    return [
        'id' => 1,
        'national_id' => FakeNationalId::withChecksum(),
        'national_id_raw' => null,
        'id_status' => 'valid',
        'full_name' => 'اسم تجريبي',
        'gender' => 'female',
        'birth_date' => '1990-05-17',
        'marital_status' => 'married',
        'address' => 'حي تجريبي 3',
        'phone_primary' => '0591234567', // @fake-pii
        'governorate_id' => 1,
        'sector_id' => 2,
        'region_id' => 3,
        'org_task_id' => 4,
    ];
}

function fakeLookups(): LookupMapCache
{
    return new class extends LookupMapCache
    {
        public function governorates(): array
        {
            return [1 => 'محافظة تجريبية'];
        }

        public function sectors(): array
        {
            return [2 => ['قاطع تجريبي', 1]];
        }

        public function regions(): array
        {
            return [3 => ['منطقة تجريبية', 2]];
        }
    };
}

it('writes a full person snapshot and an author on every seeded study', function () {
    $person = seededPersonRow();
    $snapshots = new PersonSnapshotRow([1 => 'محافظة تجريبية'], [2 => 'قاطع تجريبي'], [3 => 'منطقة تجريبية'], [4 => 'مهمة تجريبية']);
    $row = (new CaseStudyRowGenerator($snapshots, 1, 77))->row(0, $person);

    $snapshot = json_decode($row['person_snapshot'], true);
    $real = (new PersonSnapshotBuilder(fakeLookups()))->build((new Person)->forceFill($person), 'مهمة تجريبية');

    expect(array_keys($snapshot))->toBe(array_keys($real))
        ->and($snapshot)->toBe($real)
        ->and($row['created_by'])->toBe(77)
        ->and($row['updated_by'])->toBe(77)
        ->and($row['task_title'])->toBe('مهمة تجريبية')
        ->and($row['governorate_id'])->toBe(1);
});

it('keeps parity with the real builder when optional person fields are empty or a lookup is unknown', function () {
    $person = array_merge(seededPersonRow(), [
        'national_id' => null,
        'national_id_raw' => '12345',
        'id_status' => 'invalid_format',
        'gender' => null,
        'birth_date' => null,
        'marital_status' => null,
        'address' => null,
        'phone_primary' => null,
        'governorate_id' => 99,
        'sector_id' => 98,
        'region_id' => 97,
        'org_task_id' => null,
    ]);
    $snapshots = new PersonSnapshotRow([1 => 'محافظة تجريبية'], [2 => 'قاطع تجريبي'], [3 => 'منطقة تجريبية'], [4 => 'مهمة تجريبية']);
    $row = (new CaseStudyRowGenerator($snapshots, 1, 77))->row(0, $person);

    $real = (new PersonSnapshotBuilder(fakeLookups()))->build((new Person)->forceFill($person), null);

    expect(json_decode($row['person_snapshot'], true))->toBe($real)
        ->and($row['task_title'])->toBeNull()
        ->and($row['governorate_id'])->toBe(99);
});
