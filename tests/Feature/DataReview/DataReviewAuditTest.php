<?php

use App\Enums\DataReviewStatus;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    Permission::findOrCreate('data_review.manage', 'web');
    $this->reviewer = User::factory()->create()->givePermissionTo('data_review.manage');
    $this->actingAs($this->reviewer);
});

it('writes the person change and the resolution in the audit trail with the reviewer as causer', function () {
    $person = Person::factory()->create(['full_name' => 'اسم قديم']);
    $review = DataReview::factory()->create(['person_id' => $person->id, 'field' => 'full_name', 'incoming_value' => 'اسم جديد']);

    $this->putJson(route('admin.data-reviews.resolve', $review->id), ['resolution' => 'use_incoming'])->assertRedirect();

    $personEntry = Activity::query()->where('log_name', 'person')->sole();
    expect($personEntry->subject_id)->toBe($person->id)
        ->and($personEntry->causer_id)->toBe($this->reviewer->id)
        ->and($personEntry->attribute_changes['old']['full_name'])->toBe('اسم قديم')
        ->and($personEntry->attribute_changes['attributes']['full_name'])->toBe('اسم جديد');

    $reviewEntry = Activity::query()->where('log_name', 'data_review')->sole();
    expect($reviewEntry->subject_id)->toBe($review->id)->and($reviewEntry->event)->toBe('resolved');
});

it('writes only the review entry when no value is applied', function () {
    $review = DataReview::factory()->create(['person_id' => Person::factory()->create()->id]);

    $this->putJson(route('admin.data-reviews.resolve', $review->id), ['resolution' => 'keep_existing'])->assertRedirect();

    expect(Activity::query()->where('log_name', 'person')->count())->toBe(0)
        ->and(Activity::query()->where('log_name', 'data_review')->count())->toBe(1);
});

it('writes no audit entry when the resolution is refused', function () {
    $review = DataReview::factory()->create(['person_id' => Person::factory()->create()->id, 'status' => DataReviewStatus::Resolved]);

    $this->putJson(route('admin.data-reviews.resolve', $review->id), ['resolution' => 'dismissed'])->assertUnprocessable();

    expect(Activity::query()->count())->toBe(0);
});
