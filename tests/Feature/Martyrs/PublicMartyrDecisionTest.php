<?php

use App\Enums\MartyrLinkStatus;
use App\Enums\MartyrUpdateStatus;
use App\Models\Governorate;
use App\Models\MartyrUpdate;
use App\Models\User;
use App\Services\Martyrs\MartyrFormData;
use App\Services\Martyrs\MartyrRecordService;
use App\Services\Martyrs\MartyrUpdateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\PublicMartyrKit as Kit;

uses(RefreshDatabase::class);

// What the family sent, and what the staff decision does with it.
beforeEach(function () {
    $this->governorate = Governorate::factory()->create();
    $this->martyr = Kit::martyr();
    $this->reviewer = User::factory()->create();
    $this->data = MartyrFormData::fromArray(Kit::form($this->governorate));
    app(MartyrUpdateService::class)->submit($this->martyr->id, $this->data);
    $this->update = MartyrUpdate::query()->sole();
});

it('writes every field and the relatives on approval', function () {
    app(MartyrUpdateService::class)->approve($this->update->id, $this->reviewer->id);

    $martyr = $this->martyr->fresh();
    expect($martyr)->link_status->toBe(MartyrLinkStatus::Closed)->full_name->toBe('اسم تجريبي للشهيد')
        ->and($martyr->spouses)->toHaveCount(1)
        ->and($martyr->children)->toHaveCount(1)
        ->and(MartyrFormData::fromMartyr($martyr)->toArray())->toEqual($this->data->toArray())
        ->and($this->update->fresh())->status->toBe(MartyrUpdateStatus::Approved)->reviewed_by->toBe($this->reviewer->id);
});

it('leaves the record as it was on rejection and keeps the link closed', function () {
    $before = $this->martyr->fresh()->full_name;

    app(MartyrUpdateService::class)->reject($this->update->id, $this->reviewer->id, 'سبب تجريبي');

    expect($this->martyr->fresh())->full_name->toBe($before)->link_status->toBe(MartyrLinkStatus::Rejected)
        ->and($this->update->fresh())->status->toBe(MartyrUpdateStatus::Rejected)->review_note->toBe('سبب تجريبي');
});

it('decides an update once', function () {
    app(MartyrUpdateService::class)->approve($this->update->id, $this->reviewer->id);

    expect(fn () => app(MartyrUpdateService::class)->reject($this->update->id, $this->reviewer->id, 'x'))
        ->toThrow(ValidationException::class);
});

it('refuses a staff edit while an update waits, so the approval cannot undo it', function () {
    $before = $this->martyr->fresh()->full_name;

    expect(fn () => app(MartyrRecordService::class)->update($this->martyr->id, $this->data, $this->martyr->national_id, $this->reviewer->id))
        ->toThrow(ValidationException::class)
        ->and($this->martyr->fresh()->full_name)->toBe($before);
});

it('never changes the link status when staff edit the record', function () {
    app(MartyrUpdateService::class)->reject($this->update->id, $this->reviewer->id, 'سبب تجريبي');

    app(MartyrRecordService::class)->update($this->martyr->id, $this->data, $this->martyr->national_id, $this->reviewer->id);

    expect($this->martyr->fresh()->link_status)->toBe(MartyrLinkStatus::Rejected);
});
