<?php

use App\Enums\MartyrLinkStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\IntakeTestKit;
use Tests\Support\PublicIntakeKit;
use Tests\Support\PublicMartyrKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->martyr = Kit::martyr();
    $this->check = fn (?string $id = null) => $this->post(PublicIntakeKit::url('martyrs/verify'), ['national_id' => $id ?? $this->martyr->national_id]);
});

afterEach(fn () => FakeViteManifest::remove());

it('opens the form from the national id alone and keeps the typed id out of the session', function () {
    ($this->check)()->assertRedirect(PublicIntakeKit::url('martyrs/form'))->assertSessionHasNoErrors();

    expect(session('martyr.verified.martyr_id'))->toBe($this->martyr->id)
        ->and(json_encode(session()->all()))->not->toContain($this->martyr->national_id);
});

it('shows the stored data in the form with the national id read only beside it', function () {
    $response = $this->withSession(Kit::verified($this->martyr))->get(PublicIntakeKit::url('martyrs/form'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('intake/martyr-form')
            ->where('national_id', $this->martyr->national_id)
            ->where('prefill.full_name', $this->martyr->full_name)
            ->where('prefill.martyrdom_date', '2025-03-10')
            ->where('prefill.is_employed', '')
            ->missing('prefill.national_id')
            ->has('options.ranks', 6)
            ->has('options.currencies', 3));

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('says only «not found» for an id that is not stored', function (string $id) {
    ($this->check)($id)->assertRedirect(PublicIntakeKit::url('martyrs'))->assertSessionHasErrors(['verification' => 'غير موجود']);

    expect(session('martyr.verified'))->toBeNull();
})->with([fn () => FakeNationalId::withChecksum(), '123', '']);

it('gives one same answer once an update was sent, whatever became of it', function (MartyrLinkStatus $status) {
    $this->martyr->forceFill(['link_status' => $status])->save();

    ($this->check)()->assertSessionHasErrors(['verification' => __('martyrs_public.errors.already_sent')]);
    $this->withSession(Kit::verified($this->martyr))->get(PublicIntakeKit::url('martyrs/form'))
        ->assertRedirect(PublicIntakeKit::url('martyrs'))
        ->assertSessionHasErrors(['verification' => __('martyrs_public.errors.already_sent')]);
})->with([MartyrLinkStatus::Pending, MartyrLinkStatus::Closed, MartyrLinkStatus::Rejected]);

it('stops a source after too many unknown ids', function () {
    config(['intake.limits.martyr_failed_per_source_hour' => 2, 'intake.limits.martyr_verify_per_ip' => 100]);
    ($this->check)(FakeNationalId::withChecksum());
    ($this->check)(FakeNationalId::withChecksum());

    ($this->check)()->assertSessionHasErrors(['verification' => __('martyrs_public.errors.throttled')]);
});

it('has its own per-minute limit that leaves the ticket link alone', function () {
    IntakeTestKit::useKey();
    config(['intake.limits.martyr_verify_per_ip' => 1]);
    ($this->check)()->assertRedirect();

    ($this->check)()->assertStatus(429);
    $this->post(PublicIntakeKit::url('verify'), ['code' => '1', 'national_id' => '1'])->assertRedirect();
});

it('sends a visitor who never passed the check back to the start', function () {
    $this->get(PublicIntakeKit::url('martyrs/form'))->assertRedirect(PublicIntakeKit::url('martyrs'))->assertSessionHasNoErrors();
});

it('is not answered on the main host', function () {
    $this->get(PublicIntakeKit::MAIN_HOST.'/martyrs/form')->assertNotFound();
});

it('returns an expired page to the martyr start page', function () {
    Route::domain('intake.test')->middleware('intake')->name('intake.public.martyrs.probe')
        ->get('martyr-probe', fn () => throw new TokenMismatchException);

    $this->get(PublicIntakeKit::url('martyr-probe'))->assertRedirect(PublicIntakeKit::url('martyrs'))
        ->assertSessionHasErrors(['verification' => __('martyrs_public.errors.session_expired')]);
});
