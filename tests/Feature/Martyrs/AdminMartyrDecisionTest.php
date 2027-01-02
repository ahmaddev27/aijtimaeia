<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MartyrLinkStatus;
use App\Enums\MartyrUpdateStatus;
use App\Models\Governorate;
use App\Models\MartyrUpdate;
use App\Models\User;
use App\Services\Martyrs\MartyrFormData;
use App\Services\Martyrs\MartyrUpdateService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeViteManifest;
use Tests\Support\PublicMartyrKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->martyr = Kit::martyr();
    app(MartyrUpdateService::class)->submit($this->martyr->id, MartyrFormData::fromArray(Kit::form(Governorate::factory()->create())));
    $this->update = MartyrUpdate::query()->sole();
    $this->staff = User::factory()->create()->givePermissionTo('martyrs.view', 'martyrs.manage');
    $this->actingAs($this->staff);
});

afterEach(fn () => FakeViteManifest::remove());

it('shows what the pending update would change', function () {
    $this->get(route('martyrs.show', $this->martyr))->assertOk()->assertInertia(fn ($page) => $page
        ->where('pending.id', $this->update->id)
        ->where('pending.family_changed', true)
        ->where('pending.changes.0', [
            'label' => __('martyrs.attributes.full_name'),
            'before' => $this->martyr->full_name,
            'after' => 'اسم تجريبي للشهيد',
        ])
        ->where('pending.changes', fn ($changes) => collect($changes)->pluck('label')->doesntContain(__('martyrs.attributes.martyrdom_date')))
        ->where('pending.spouses.0.is_alive', __('martyrs_admin.yes'))
        ->where('pending.children.0.gender', 'ذكر')
        ->where('history.0.status.value', 'pending'));
});

it('approves the update and closes the link', function () {
    $this->post(route('martyrs.updates.approve', $this->update))->assertRedirect()->assertSessionHasNoErrors();

    expect($this->martyr->fresh())->full_name->toBe('اسم تجريبي للشهيد')->link_status->toBe(MartyrLinkStatus::Closed)
        ->and($this->update->fresh())->status->toBe(MartyrUpdateStatus::Approved)->reviewed_by->toBe($this->staff->id);

    $this->get(route('martyrs.show', $this->martyr))->assertInertia(fn ($page) => $page
        ->where('pending', null)
        ->where('history.0.reviewer', $this->staff->name));
});

it('needs a note to reject, then keeps the record and the closed link', function () {
    $this->post(route('martyrs.updates.reject', $this->update), ['note' => ''])->assertSessionHasErrors('note');

    $this->post(route('martyrs.updates.reject', $this->update), ['note' => 'سبب تجريبي'])->assertSessionHasNoErrors();

    expect($this->martyr->fresh())->full_name->toBe($this->martyr->full_name)->link_status->toBe(MartyrLinkStatus::Rejected)
        ->and($this->update->fresh())->status->toBe(MartyrUpdateStatus::Rejected)->review_note->toBe('سبب تجريبي');
});

it('refuses a second decision', function () {
    $this->post(route('martyrs.updates.approve', $this->update));

    $this->post(route('martyrs.updates.reject', $this->update), ['note' => 'سبب تجريبي'])->assertSessionHasErrors('update');

    expect($this->update->fresh()->status)->toBe(MartyrUpdateStatus::Approved);
});

it('lets only a manager decide', function () {
    $this->actingAs(User::factory()->create()->givePermissionTo('martyrs.view'));

    $this->post(route('martyrs.updates.approve', $this->update))->assertForbidden();
    $this->post(route('martyrs.updates.reject', $this->update), ['note' => 'سبب تجريبي'])->assertForbidden();

    expect($this->update->fresh()->status)->toBe(MartyrUpdateStatus::Pending);
});

it('audits the decision without any value of the record', function () {
    $this->post(route('martyrs.updates.approve', $this->update));

    $entries = Activity::query()->where('log_name', AuditLogName::Martyr->value)->get();
    expect($entries->pluck('event'))->toContain(AuditEvent::StatusChanged->value)
        ->and($entries->toJson(JSON_UNESCAPED_UNICODE))->not->toContain('اسم تجريبي للشهيد')->not->toContain($this->martyr->national_id);
});
