<?php

use App\Enums\RoleName;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    RateLimiter::clear('export');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->own = Governorate::factory()->create();
    $this->other = Governorate::factory()->create();
    $this->staff = User::factory()->create(['governorate_id' => $this->own->id])->assignRole(RoleName::GovernorateStaff->value);
    $this->ownCase = ExternalCase::factory()->create(['governorate_id' => $this->own->id]);
    $this->otherCase = ExternalCase::factory()->create(['governorate_id' => $this->other->id]);
    $this->ownBatch = ExternalCaseBatch::factory()->create(['governorate_id' => $this->own->id, 'batch_number' => 3, 'batch_year' => 2026]);
    $this->otherBatch = ExternalCaseBatch::factory()->create(['governorate_id' => $this->other->id, 'batch_number' => 4, 'batch_year' => 2026]);
});
afterEach(fn () => FakeViteManifest::remove());

function exportedRowCount(string $xlsx): int
{
    $path = tempnam(sys_get_temp_dir(), 'gs');
    file_put_contents($path, $xlsx);
    $reader = new Reader;
    $reader->open($path);
    $count = 0;
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $count++;
        }
        break;
    }
    $reader->close();
    unlink($path);

    return $count;
}

it('lists only the cases and the batches of its own governorate', function () {
    $this->actingAs($this->staff);

    $cases = $this->get(route('external-cases.index'))->assertOk()->viewData('page')['props']['cases']['data'];
    $batches = $this->get(route('external-case-batches.index'))->assertOk()->viewData('page')['props']['batches']['data'];

    expect(collect($cases)->pluck('id')->all())->toBe([$this->ownCase->id])
        ->and($batches)->toHaveCount(1);
});

it('opens its own case, edit form and letter', function () {
    $this->actingAs($this->staff);

    $this->get(route('external-cases.show', $this->ownCase))->assertOk();
    $this->get(route('external-cases.edit', $this->ownCase))->assertOk();
    $this->get(route('external-case-batches.show', $this->ownBatch))->assertOk();
});

it('is refused every read and write on a case of another governorate', function () {
    $this->actingAs($this->staff);

    $this->get(route('external-cases.show', $this->otherCase))->assertForbidden();
    $this->get(route('external-cases.edit', $this->otherCase))->assertForbidden();
    $this->get(route('external-cases.letter', $this->otherCase))->assertForbidden();
    $this->post(route('external-cases.decision', $this->otherCase), ['decision' => 'approved'])->assertForbidden();

    expect($this->otherCase->fresh()->status)->toBe($this->otherCase->status);
});

it('is refused a batch of another governorate: page, pdf and excel', function () {
    $this->actingAs($this->staff);

    $this->get(route('external-case-batches.show', $this->otherBatch))->assertForbidden();
    $this->get(route('external-case-batches.pdf', $this->otherBatch))->assertForbidden();
    $this->get(route('external-case-batches.excel', $this->otherBatch))->assertForbidden();
});

it('exports only the cases of its own governorate', function () {
    $response = $this->actingAs($this->staff)->get(route('external-cases.export'))->assertOk();

    expect(exportedRowCount($response->streamedContent()))->toBe(2);
});

it('cannot delete a case, even its own', function () {
    $this->actingAs($this->staff)->delete(route('external-cases.destroy', $this->ownCase))->assertForbidden();

    expect(ExternalCase::query()->whereKey($this->ownCase->id)->exists())->toBeTrue();
});

it('sees nothing when the governorate is missing, and ignores a governorate filter outside its own', function () {
    $response = $this->actingAs($this->staff)->get(route('external-cases.index', ['governorate_id' => $this->other->id]));
    expect($response->viewData('page')['props']['cases']['data'])->toBe([]);

    $this->staff->forceFill(['governorate_id' => null])->save();
    $none = $this->get(route('external-cases.index'))->viewData('page')['props']['cases']['data'];
    expect($none)->toBe([]);
});

it('holds no cross-governorate or admin route: users, roles and intake pages are 403', function () {
    $this->actingAs($this->staff);

    $this->get(route('admin.users.index'))->assertForbidden();
    $this->get(route('roles.index'))->assertForbidden();
    $this->get(route('admin.intake-tickets.index'))->assertForbidden();
    $this->get(route('admin.member-intake.index'))->assertForbidden();
});
