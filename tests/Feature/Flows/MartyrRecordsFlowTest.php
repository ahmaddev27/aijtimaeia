<?php

use App\Enums\MartyrLinkStatus;
use App\Models\Governorate;
use App\Models\MartyrUpdate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeViteManifest;
use Tests\Support\PublicIntakeKit;
use Tests\Support\PublicMartyrKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->governorate = Governorate::factory()->create();
    $this->martyr = Kit::martyr();
    $this->verify = fn () => $this->post(PublicIntakeKit::url('martyrs/verify'), ['national_id' => $this->martyr->national_id]);
    // The public requests leave their host as the current one, so the staff URLs name theirs.
    $this->staffUrl = fn (string $name, mixed $params = []) => PublicIntakeKit::MAIN_HOST.route($name, $params, false);
    $this->familySends = function (): MartyrUpdate {
        ($this->verify)()->assertRedirect(PublicIntakeKit::url('martyrs/form'));
        $this->withSession(Kit::verified($this->martyr))
            ->post(PublicIntakeKit::url('martyrs/form'), Kit::form($this->governorate))
            ->assertRedirect(PublicIntakeKit::url('martyrs/done'));

        return MartyrUpdate::query()->sole();
    };
    $this->refusedAgain = fn () => ($this->verify)()
        ->assertSessionHasErrors(['verification' => __('martyrs_public.errors.already_sent')]);
    $this->asStaff = fn () => $this->actingAs(User::factory()->create()->givePermissionTo('martyrs.view', 'martyrs.manage'));
});

afterEach(fn () => FakeViteManifest::remove());

it('takes a family update through approval and never opens the link again', function () {
    $update = ($this->familySends)();
    ($this->refusedAgain)();

    ($this->asStaff)()->post(($this->staffUrl)('martyrs.updates.approve', $update->id))->assertSessionHasNoErrors();

    $this->get(($this->staffUrl)('martyrs.show', $this->martyr->id))->assertOk()
        ->assertInertia(fn ($page) => $page->where('martyr.link_status.value', 'closed'));
    ($this->refusedAgain)();
    expect($this->martyr->fresh()->full_name)->toBe('اسم تجريبي للشهيد');
});

it('keeps the link closed after a rejection and leaves the correction to the staff', function () {
    $update = ($this->familySends)();

    ($this->asStaff)()->post(($this->staffUrl)('martyrs.updates.reject', $update->id), ['note' => 'سبب تجريبي'])
        ->assertSessionHasNoErrors();
    ($this->refusedAgain)();

    $this->put(($this->staffUrl)('martyrs.update', $this->martyr->id), [
        'full_name' => 'اسم صححه الموظف', 'national_id' => $this->martyr->national_id,
    ])->assertSessionHasNoErrors();

    expect($this->martyr->fresh())->full_name->toBe('اسم صححه الموظف')->link_status->toBe(MartyrLinkStatus::Rejected);
    ($this->refusedAgain)();
});
