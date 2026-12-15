<?php

use App\Models\CaseStudy;
use App\Models\Person;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
    RateLimiter::clear('export');
});
afterEach(fn () => FakeViteManifest::remove());

it('walks the monthly sheet from the list page to the downloaded file and its audit entry', function () {
    $person = Person::factory()->create();
    CaseStudy::factory()->disbursed()->create(['person_id' => $person->id, 'disbursed_at' => '2025-01-15 09:00:00', 'sender_name' => 'جهة التدفق']);
    CaseStudy::factory()->create(['letter_date' => '2025-01-15']);
    foreach (['case_studies.view', 'case_studies.export'] as $name) {
        Permission::findOrCreate($name, 'web');
    }
    $user = User::factory()->create()->givePermissionTo(['case_studies.view', 'case_studies.export']);
    $storageBefore = StorageSnapshot::files();

    $this->actingAs($user)->get(route('case-studies.index'))->assertOk()->assertInertia(fn ($page) => $page
        ->where('can.monthly_sheet', true)
        ->where('options.sheet_bases.disbursed', 'تاريخ الصرف')
        ->where('options.sheet_bases.rejected', 'تاريخ الرفض')
        ->where('options.sheet_bases.pending', 'تاريخ الكتاب'));

    $file = $this->get(route('exports.download', ['type' => 'case_study_contact_sheet', 'month' => '2025-01', 'status' => 'disbursed']));
    $file->assertOk();

    expect(substr($file->streamedContent(), 0, 2))->toBe('PK')
        ->and(Activity::query()->where('log_name', 'export')->latest('id')->firstOrFail()->properties['rows'])->toBe(1)
        ->and(StorageSnapshot::files())->toBe($storageBefore);
});

it('hides the button from a user who can view but not export', function () {
    Permission::findOrCreate('case_studies.view', 'web');
    $user = User::factory()->create()->givePermissionTo('case_studies.view');

    $this->actingAs($user)->get(route('case-studies.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('can.monthly_sheet', false));
});
