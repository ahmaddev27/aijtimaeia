<?php

use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Models\GovernorateBudgetEntry;
use App\Models\GovernorateIntakeQuota;
use App\Models\GovernorateLetter;
use App\Models\IntakeTicket;
use App\Models\IntakeTicketBatch;
use App\Models\MemberRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    IntakeTestKit::useKey();
});
afterEach(fn () => FakeViteManifest::remove());

function governorateManager(): User
{
    Permission::findOrCreate('lookups.manage', 'web');

    return User::factory()->create()->givePermissionTo('lookups.manage');
}

/** Makes one record in the table named by the kind, pointing at the governorate under test. */
function makeGovernorateReference(string $kind, int $id): void
{
    match ($kind) {
        'case study' => CaseStudy::factory()->create(['governorate_id' => $id]),
        'budget entry' => GovernorateBudgetEntry::query()->create([
            'governorate_id' => $id, 'currency' => 'USD', 'amount' => 10, 'entry_date' => '2026-01-05',
        ]),
        'intake quota' => GovernorateIntakeQuota::query()->create([
            'governorate_id' => $id, 'period' => '2026-01-01', 'quota' => 5,
        ]),
        'intake ticket' => IntakeTicket::factory()->create(['governorate_id' => $id]),
        'member request' => MemberRequest::factory()->create(['governorate_id' => $id]),
        'governorate letter' => GovernorateLetter::factory()->create(['governorate_id' => $id]),
        'external person' => ExternalPerson::factory()->create(['governorate_id' => $id]),
        'external case' => ExternalCase::factory()->create(['governorate_id' => $id]),
        'external batch' => ExternalCaseBatch::factory()->create(['governorate_id' => $id]),
        'correspondence' => Correspondence::query()->create([
            'kind' => 'group', 'outgoing_number' => 1, 'outgoing_year' => 2026, 'letter_date' => '2026-01-05',
            'governorate_id' => $id, 'currency' => 'USD', 'total_amount' => 10, 'studies_count' => 1,
            'recipient_name' => 'جهة تجريبية', 'signatory_name' => 'موقع تجريبي',
        ]),
        'intake ticket batch' => IntakeTicketBatch::query()->create([
            'governorate_id' => $id, 'period' => '2026-01-01', 'ticket_count' => 3,
        ]),
    };
}

it('refuses to delete a governorate that any record points at, with the in-use message', function (string $kind) {
    $governorate = Governorate::factory()->create();
    makeGovernorateReference($kind, $governorate->id);

    $this->actingAs(governorateManager())
        ->deleteJson(route('admin.lookups.destroy', ['type' => 'governorate', 'id' => $governorate->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lookup' => __('lookups.errors.in_use', ['type' => 'محافظة'])]);

    expect(Governorate::query()->whereKey($governorate->id)->exists())->toBeTrue();
})->with(['case study', 'budget entry', 'intake quota', 'intake ticket', 'member request', 'governorate letter', 'external person', 'external case', 'external batch', 'correspondence', 'intake ticket batch']);

it('deletes a governorate that nothing points at', function () {
    $governorate = Governorate::factory()->create();

    $this->actingAs(governorateManager())
        ->deleteJson(route('admin.lookups.destroy', ['type' => 'governorate', 'id' => $governorate->id]))
        ->assertRedirect();

    expect(Governorate::query()->whereKey($governorate->id)->exists())->toBeFalse();
});

it('refuses to deactivate a governorate that has an active account, and allows it once the account is off', function () {
    $governorate = Governorate::factory()->create(['is_active' => true]);
    $account = User::factory()->governorateAccount($governorate)->create();
    $manager = governorateManager();
    $payload = ['name' => $governorate->name, 'is_active' => false];
    $route = route('admin.lookups.update', ['type' => 'governorate', 'id' => $governorate->id]);

    $this->actingAs($manager)->putJson($route, $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['lookup' => __('lookups.errors.has_active_account')]);
    expect($governorate->fresh()->is_active)->toBeTrue();

    $account->update(['is_active' => false]);
    $this->actingAs($manager)->putJson($route, $payload)->assertRedirect();
    expect($governorate->fresh()->is_active)->toBeFalse();
});

it('still renames a governorate that has an active account', function () {
    $governorate = Governorate::factory()->create(['is_active' => true]);
    User::factory()->governorateAccount($governorate)->create();

    $this->actingAs(governorateManager())
        ->putJson(route('admin.lookups.update', ['type' => 'governorate', 'id' => $governorate->id]), ['name' => 'اسم جديد تجريبي', 'is_active' => true])
        ->assertRedirect();

    expect($governorate->fresh()->name)->toBe('اسم جديد تجريبي');
});
