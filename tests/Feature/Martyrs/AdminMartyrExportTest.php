<?php

use App\Enums\AuditLogName;
use App\Enums\MartyrLinkStatus;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\PublicMartyrKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    RateLimiter::clear('export');
});

/** @return list<list<mixed>> */
function martyrExportRows(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'martyrs');
    file_put_contents($path, $xlsx);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        break;
    }
    $reader->close();
    unlink($path);

    return $rows;
}

it('exports the filtered records and audits the filter names only', function () {
    $wanted = Kit::martyr(['agent_phone' => '0591111111']); // @fake-pii
    Kit::martyr()->update(['link_status' => MartyrLinkStatus::Closed]);
    $this->actingAs(User::factory()->create()->givePermissionTo('martyrs.export'));

    $response = $this->get(route('exports.download', ['type' => 'martyrs', 'link_status' => 'open']))
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $rows = martyrExportRows($response->streamedContent());
    $flat = collect($rows)->flatten();

    expect($flat)->toContain($wanted->full_name, $wanted->national_id, '0591111111') // @fake-pii
        ->and($flat->filter(fn ($cell) => $cell === MartyrLinkStatus::Closed->label()))->toBeEmpty();

    $entry = Activity::query()->where('log_name', AuditLogName::Export->value)->sole()->properties;
    expect($entry['table'])->toBe('martyrs')->and($entry['rows'])->toBe(1)->and($entry['filter_keys'])->toBe(['link_status']);
});

it('refuses the export without its permission', function () {
    $this->actingAs(User::factory()->create()->givePermissionTo('martyrs.view', 'martyrs.manage'));

    $this->get(route('exports.download', ['type' => 'martyrs']))->assertForbidden();
});
