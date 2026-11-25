<?php

use App\Models\Governorate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    RateLimiter::clear('export');
});

// Phones (Android Chrome, iOS Safari) save a file only when it arrives as an attachment with a plain, safe name.
it('serves every export as an attachment with an ASCII file name', function (string $type, string $permission, string $extension) {
    $user = User::factory()->create()->givePermissionTo($permission);

    // The persons export refuses to run without a search or a filter.
    $filter = $type === 'persons' ? ['governorate_id' => Governorate::factory()->create()->id] : [];

    $disposition = (string) $this->actingAs($user)
        ->get(route('exports.download', ['type' => $type, 'format' => $extension, ...$filter]))
        ->assertOk()
        ->headers->get('Content-Disposition');

    expect($disposition)->toStartWith('attachment;')
        ->and($disposition)->toMatch('/filename="?[A-Za-z0-9._-]+\.'.$extension.'"?/');
})->with([
    'persons xlsx' => ['persons', 'persons.export', 'xlsx'],
    'audit log xlsx' => ['activity_log', 'audit.view', 'xlsx'],
    'data reviews xlsx' => ['data_reviews', 'data_review.manage', 'xlsx'],
]);

it('encodes a non-ASCII file name with RFC 5987 so an Arabic name survives', function () {
    $body = function () {
        echo 'x';
    };
    $disposition = response()->streamDownload($body, 'تقرير.xlsx')->headers->get('Content-Disposition');

    expect($disposition)->toStartWith('attachment;')
        ->and($disposition)->toContain("filename*=utf-8''");
});
