<?php

use App\Enums\LookupType;
use App\Enums\RoleName;
use App\Models\Governorate;
use App\Models\Martyr;
use App\Models\MartyrUpdate;
use App\Repositories\Contracts\LookupRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('holds one update per martyr at most', function () {
    $update = MartyrUpdate::factory()->create();

    expect(fn () => MartyrUpdate::factory()->create(['martyr_id' => $update->martyr_id]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('keeps a governorate in use while a record points at it from any column', function (string $column) {
    $governorate = Governorate::factory()->create();
    Martyr::factory()->create([$column => $governorate->id]);

    expect(app(LookupRepository::class)->usedByRecords(LookupType::Governorate, $governorate->id))->toBeTrue();
})->with(['governorate_id', 'before_governorate_id', 'family_governorate_id']);

it('keeps the search name in step with the name', function () {
    $martyr = Martyr::factory()->create(['full_name' => 'أحمد تجربة']);

    expect($martyr->search_name)->toBe('احمد تجربه');
});

it('gives an existing system manager the martyr permissions and no other role', function () {
    $manager = Role::findOrCreate(RoleName::SystemManager->value, 'web');
    $other = Role::findOrCreate(RoleName::DataEntry->value, 'web');

    (require database_path('migrations/2027_01_02_100002_add_martyr_permissions.php'))->up();

    expect($manager->fresh()->permissions->pluck('name')->all())->toContain('martyrs.view', 'martyrs.manage', 'martyrs.export')
        ->and($other->fresh()->permissions)->toBeEmpty();
});
