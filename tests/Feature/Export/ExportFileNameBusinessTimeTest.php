<?php

use App\Models\Governorate;
use App\Models\User;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;

uses(RefreshDatabase::class);

// 22:30 UTC on 10 March is already 11 March in the stand-in business zone, so the date and the hour both differ.
beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    RateLimiter::clear('export');
    $instant = Carbon::parse('2026-03-10 22:30:15', 'UTC');
    Carbon::setTestNow($instant);
    CarbonImmutable::setTestNow($instant);
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

/** The stamp the zone-aware clock gives for the frozen instant, so the test never hard-codes a real zone. */
function businessStamp(): string
{
    return Carbon::parse('2026-03-10 22:30:15', 'UTC')->setTimezone(BusinessTime::zone())->format('Ymd-His');
}

function fileNameOf($response): string
{
    $response->streamedContent();
    preg_match('/filename="?([^";]+)"?/', (string) $response->headers->get('Content-Disposition'), $match);

    return $match[1] ?? '';
}

it('stamps a file name in business time, not UTC', function () {
    expect(businessStamp())->not->toBe('20260310-223015')
        ->and(BusinessTime::fileStamp())->toBe(businessStamp());
});

it('names the generic exports with the business time', function (Closure $url, string $permission, string $prefix) {
    $user = tap(User::factory()->create())->givePermissionTo($permission);

    $name = fileNameOf($this->actingAs($user)->get($url()));

    expect($name)->toBe($prefix.'-'.businessStamp().'.xlsx');
})->with([
    'persons (export manager)' => [fn () => route('exports.download', ['type' => 'persons', 'governorate_id' => Governorate::factory()->create()->id]), 'persons.export', 'persons'],
    'persons (legacy route)' => [fn () => route('persons.export', ['governorate_id' => Governorate::factory()->create()->id]), 'persons.export', 'persons'],
    'audit log' => [fn () => route('audit.export'), 'audit.view', 'audit-log'],
    'data reviews' => [fn () => route('admin.data-reviews.export'), 'data_review.manage', 'data-reviews'],
]);
