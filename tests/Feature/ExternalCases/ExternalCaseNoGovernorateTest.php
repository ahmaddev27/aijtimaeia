<?php

use App\Models\ExternalCase;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

afterEach(fn () => FakeViteManifest::remove());

// The users form can no longer set or clear a staff member's governorate, so a staff user may hold it as null.
// Such a user reaches no governorate: an empty list and a 403 on a case, never a server error.
it('shows a staff user without a governorate an empty list and refuses a case', function () {
    FakeViteManifest::install();
    $case = ExternalCase::factory()->create(['governorate_id' => Governorate::factory()->create()->id]);
    $this->actingAs(Ext::clerk(null));

    $list = $this->get(route('external-cases.index'));

    $list->assertOk();
    expect($list->viewData('page')['props']['cases']['data'])->toBe([]);
    $this->get(route('external-cases.show', $case))->assertForbidden();
});
