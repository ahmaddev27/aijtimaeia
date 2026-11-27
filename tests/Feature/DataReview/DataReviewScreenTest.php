<?php

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    FakeViteManifest::install();
    Permission::findOrCreate('data_review.manage', 'web');
    $this->reviewer = User::factory()->create()->givePermissionTo('data_review.manage');
});

afterEach(fn () => FakeViteManifest::remove());

it('answers 403 on the list and the resolve action without data_review.manage', function () {
    $review = DataReview::factory()->create();
    $this->actingAs(User::factory()->create());

    $this->get(route('admin.data-reviews.index'))->assertForbidden();
    $this->putJson(route('admin.data-reviews.resolve', $review->id), ['resolution' => 'dismissed'])->assertForbidden();
    expect($review->fresh()->status)->toBe(DataReviewStatus::Open);
});

it('lists open items by default, ordered by id, with person and sources', function () {
    $person = Person::factory()->create();
    $first = DataReview::factory()->create(['person_id' => $person->id]);
    $second = DataReview::factory()->create();
    DataReview::factory()->create(['status' => DataReviewStatus::Resolved]);

    $this->actingAs($this->reviewer)->get(route('admin.data-reviews.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('admin/data-reviews/index')
            ->where('filters.status', 'open')
            ->has('reviews.data', 2)
            ->where('reviews.data.0.id', $first->id)
            ->where('reviews.data.0.person.id', $person->id)
            ->where('reviews.data.0.existing_source', 'الملف الأساسي')
            ->where('reviews.data.1.id', $second->id)
            ->where('reviews.data.1.person', null));
});

it('filters by status, type and field', function () {
    DataReview::factory()->create(['status' => DataReviewStatus::Resolved]);
    $phone = DataReview::factory()->create(['type' => DataReviewType::PhoneConflict, 'field' => 'phone_primary']);
    DataReview::factory()->create();

    $this->actingAs($this->reviewer);

    $this->get(route('admin.data-reviews.index', ['status' => 'resolved']))
        ->assertInertia(fn ($page) => $page->has('reviews.data', 1));
    $this->get(route('admin.data-reviews.index', ['type' => 'phone_conflict']))
        ->assertInertia(fn ($page) => $page->has('reviews.data', 1)->where('reviews.data.0.id', $phone->id));
    $this->get(route('admin.data-reviews.index', ['field' => 'phone_primary']))
        ->assertInertia(fn ($page) => $page->has('reviews.data', 1));
});

it('rejects an unknown filter and a page size above 100', function () {
    $this->actingAs($this->reviewer);

    $this->getJson(route('admin.data-reviews.index', ['status' => 'nope', 'per_page' => 101]))
        ->assertUnprocessable()->assertJsonValidationErrors(['status', 'per_page']);
});

it('filters the list to one person and keeps the filter in the response', function () {
    $person = Person::factory()->create();
    $mine = DataReview::factory()->create(['person_id' => $person->id]);
    DataReview::factory()->create(['person_id' => Person::factory()->create()->id]);

    $this->actingAs($this->reviewer)->get(route('admin.data-reviews.index', ['person' => $person->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.person', $person->id)
            ->has('reviews.data', 1)
            ->where('reviews.data.0.id', $mine->id));
});

it('rejects a person filter that is not a number', function () {
    $this->actingAs($this->reviewer)->getJson(route('admin.data-reviews.index', ['person' => 'abc']))
        ->assertUnprocessable();
});

it('shows gender values with their Arabic labels', function () {
    DataReview::factory()->create([
        'type' => DataReviewType::GenderConflict, 'field' => 'gender',
        'existing_value' => 'male', 'incoming_value' => 'female',
    ]);

    $this->actingAs($this->reviewer)->get(route('admin.data-reviews.index'))
        ->assertInertia(fn ($page) => $page
            ->where('reviews.data.0.existing_value', 'ذكر')
            ->where('reviews.data.0.incoming_value', 'أنثى'));
});
