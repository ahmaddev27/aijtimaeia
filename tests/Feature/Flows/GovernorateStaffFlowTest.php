<?php

use App\Enums\ExternalCaseStatus;
use App\Enums\RoleName;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use App\Models\User;
use App\Support\IntakePeriod;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AuthorizationHelpers;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks the ready role from the admin to a batch, keeping other governorates out', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $own = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    $otherCase = ExternalCase::factory()->create(['governorate_id' => $other->id]);

    // The admin creates the account, then gives it the role through the access form.
    $this->actingAs(AuthorizationHelpers::superAdmin())
        ->post(route('admin.users.store'), ['name' => 'موظف تجريبي', 'username' => 'flow.staff', 'governorate_id' => $own->id])
        ->assertSessionHasNoErrors();
    $staff = User::query()->where('username', 'flow.staff')->firstOrFail();
    // A new account must change its one-time password first; the walk starts after that step.
    $staff->forceFill(['must_change_password' => false])->save();
    $this->put(route('admin.users.access.update', $staff), ['roles' => [RoleName::GovernorateStaff->value]])->assertSessionHasNoErrors();
    $this->get(route('admin.users.index', ['role' => RoleName::GovernorateStaff->value, 'governorate_id' => $own->id]))->assertOk();

    // The governorate user enters, decides, batches and prints a case of their own governorate. Their sign-in starts a
    // new session: the admin's session still holds the admin's password hash, which AuthenticateSession would read as a
    // changed password and sign the new user out.
    $this->flushSession();
    $this->actingAs($staff)->post(route('external-cases.store'), Ext::payload($own))->assertSessionHasNoErrors();
    $case = ExternalCase::query()->where('governorate_id', $own->id)->firstOrFail();
    $this->post(route('external-cases.decision', $case), ['decision' => 'approved'])->assertRedirect();
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::GovernorateApproved);

    $this->post(route('external-case-batches.store'), ['case_ids' => [$case->id]])->assertRedirect();
    $batch = ExternalCaseBatch::query()->sole();
    $pdf = $this->get(route('external-case-batches.pdf', $batch))->assertOk();
    expect(substr($pdf->streamedContent(), 0, 5))->toBe('%PDF-');

    // Another governorate stays closed, and the admin area too.
    $this->get(route('external-cases.show', $otherCase))->assertForbidden();
    $this->post(route('external-cases.decision', $otherCase), ['decision' => 'approved'])->assertForbidden();
    $this->get(route('admin.users.index'))->assertForbidden();
});

it('walks the staff from a quota set by the admin to a ticket and the switch of their governorate only', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    IntakeTestKit::useKey();
    $own = Governorate::factory()->create(['intake_open' => false]);
    $other = Governorate::factory()->create(['intake_open' => false]);
    $month = IntakePeriod::toMonth(IntakePeriod::current());
    $staff = User::factory()->create(['governorate_id' => $own->id])->assignRole(RoleName::GovernorateStaff->value);

    // The admin sets the quota: it is the one step the staff cannot take.
    $this->actingAs(IntakeTestKit::manager())
        ->putJson(route('admin.intake-tickets.quota'), ['governorate_id' => $own->id, 'period' => $month, 'quota' => 2])
        ->assertRedirect();

    $this->flushSession();
    $this->actingAs($staff)->get(route('admin.intake-tickets.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->has('overview', 1)->where('overview.0.id', $own->id)->where('overview.0.quota', 2));
    $codes = $this->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $own->id, 'period' => $month, 'count' => 2])
        ->assertCreated()->json('codes');
    expect($codes)->toHaveCount(2);
    $this->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $own->id, 'period' => $month, 'count' => 1])->assertUnprocessable();

    $this->putJson(route('admin.member-intake.update', $own->id), ['open' => true])->assertRedirect();
    expect($own->refresh()->intake_open)->toBeTrue();

    // Another governorate and the quota stay closed.
    $this->postJson(route('admin.intake-tickets.generate'), ['governorate_id' => $other->id, 'period' => $month, 'count' => 1])->assertForbidden();
    $this->putJson(route('admin.member-intake.update', $other->id), ['open' => true])->assertForbidden();
    $this->putJson(route('admin.intake-tickets.quota'), ['governorate_id' => $own->id, 'period' => $month, 'quota' => 99])->assertForbidden();
    expect($other->refresh()->intake_open)->toBeFalse();
});
