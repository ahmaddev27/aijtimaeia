<?php

use App\Enums\MartyrLinkStatus;
use App\Enums\MartyrUpdateStatus;
use App\Models\Governorate;
use App\Models\MartyrUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\PublicIntakeKit;
use Tests\Support\PublicMartyrKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->governorate = Governorate::factory()->create();
    $this->martyr = Kit::martyr();
    $this->submit = fn (array $body = []) => $this->withSession(Kit::verified($this->martyr))
        ->post(PublicIntakeKit::url('martyrs/form'), Kit::form($this->governorate, $body));
});

afterEach(fn () => FakeViteManifest::remove());

it('keeps the update pending and leaves the stored record as it was', function () {
    $before = $this->martyr->full_name;

    ($this->submit)()->assertRedirect(PublicIntakeKit::url('martyrs/done'));

    $update = MartyrUpdate::query()->sole();
    expect($update->status)->toBe(MartyrUpdateStatus::Pending)
        ->and($update->data['full_name'])->toBe('اسم تجريبي للشهيد')
        ->and($update->data['salary'])->toBe('1500.00')
        ->and($update->data['spouses'][0]['is_alive'])->toBeTrue()
        ->and($this->martyr->fresh())->full_name->toBe($before)->link_status->toBe(MartyrLinkStatus::Pending);
});

it('takes one update only, ever', function () {
    ($this->submit)();

    ($this->submit)()->assertRedirect(PublicIntakeKit::url('martyrs'))
        ->assertSessionHasErrors(['verification' => __('martyrs_public.errors.already_sent')]);

    expect(MartyrUpdate::query()->count())->toBe(1);
});

it('does not use up the one update when a field is invalid', function () {
    ($this->submit)(['agent_phone' => '', 'martyrdom_date' => '1980-01-01'])
        ->assertRedirect(PublicIntakeKit::url('martyrs/form'))
        ->assertSessionHasErrors(['agent_phone', 'martyrdom_date']);

    expect(MartyrUpdate::query()->count())->toBe(0)->and($this->martyr->fresh()->link_status)->toBe(MartyrLinkStatus::Open);
});

it('requires the fields that depend on another one', function () {
    ($this->submit)(['employer' => '', 'rank' => 'other', 'children' => [['full_name' => 'ابن']]])
        ->assertSessionHasErrors(['employer', 'rank_other', 'children.0.gender', 'children.0.birth_date', 'children.0.health_status']);
});

it('empties the fields that do not apply', function () {
    ($this->submit)(['is_employed' => '0', 'marital_status' => 'single', 'rank_other' => 'مسمى'])->assertSessionHasNoErrors();

    $data = MartyrUpdate::query()->sole()->data;
    expect($data)->employer->toBeNull()->salary->toBeNull()->rank_other->toBeNull()->spouses->toBe([])->children->toBe([]);
});

it('accepts a wrong check digit only when the record already holds that id', function () {
    $typo = FakeNationalId::withChecksum(false);

    ($this->submit)(['agent_national_id' => $typo])->assertSessionHasErrors(['agent_national_id']);

    $this->martyr->forceFill(['agent_national_id' => $typo])->save();
    ($this->submit)(['agent_national_id' => $typo])->assertSessionHasNoErrors();
});

it('audits the submit without any typed value', function () {
    ($this->submit)();

    expect(Activity::query()->get()->toJson(JSON_UNESCAPED_UNICODE))
        ->not->toContain($this->martyr->national_id)
        ->not->toContain('وكيل تجريبي');
});

it('refuses a submit without a verified state', function () {
    $this->post(PublicIntakeKit::url('martyrs/form'), Kit::form($this->governorate))
        ->assertRedirect(PublicIntakeKit::url('martyrs'))->assertSessionHasErrors(['verification']);

    expect(MartyrUpdate::query()->count())->toBe(0);
});

it('opens the thank-you page only right after a save', function () {
    $this->get(PublicIntakeKit::url('martyrs/done'))->assertRedirect(PublicIntakeKit::url('martyrs'));
    $this->withSession(['martyr.done' => true])->get(PublicIntakeKit::url('martyrs/done'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('intake/martyr-done'));
});
