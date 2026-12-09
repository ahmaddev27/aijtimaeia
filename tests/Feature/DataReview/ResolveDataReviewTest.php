<?php

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Support\ArabicNormalizer;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    FakeViteManifest::install();
    Permission::findOrCreate('data_review.manage', 'web');
    $this->reviewer = User::factory()->create()->givePermissionTo('data_review.manage');
    $this->actingAs($this->reviewer);
});

afterEach(fn () => FakeViteManifest::remove());

/** @param  array<string, mixed>  $attributes */
function reviewFor(?Person $person, string $field, ?string $incoming, array $attributes = []): DataReview
{
    return DataReview::factory()->create([
        'person_id' => $person?->id, 'field' => $field, 'incoming_value' => $incoming, ...$attributes,
    ]);
}

/** @param  array<string, mixed>  $extra */
function resolveReview(DataReview $review, string $resolution, array $extra = []): TestResponse
{
    return test()->putJson(route('admin.data-reviews.resolve', $review->id), ['resolution' => $resolution, ...$extra]);
}

it('applies the incoming name through the person service and closes the item', function () {
    $person = Person::factory()->create(['full_name' => 'اسم قديم', 'search_name' => 'اسم قديم']);
    $review = reviewFor($person, 'full_name', 'محمد   أحمد');
    $version = DataVersion::current();

    resolveReview($review, 'use_incoming', ['note' => 'مطابق للوثيقة'])->assertRedirect();

    $person->refresh();
    expect($person->full_name)->toBe('محمد أحمد')
        ->and($person->search_name)->toBe(ArabicNormalizer::forSearch('محمد أحمد'))
        ->and($person->updated_by)->toBe($this->reviewer->id);
    $review->refresh();
    expect($review->status)->toBe(DataReviewStatus::Resolved)
        ->and($review->resolution)->toBe('use_incoming')
        ->and($review->resolution_note)->toBe('مطابق للوثيقة')
        ->and($review->resolved_by)->toBe($this->reviewer->id)
        ->and($review->resolved_at)->not->toBeNull()
        ->and(DataVersion::current())->toBe($version + 1);
});

it('moves a resolved item from the open list to the resolved filter', function () {
    $review = reviewFor(Person::factory()->create(), 'full_name', 'اسم جديد');
    resolveReview($review, 'use_incoming')->assertRedirect();

    $this->get(route('admin.data-reviews.index'))->assertInertia(fn ($page) => $page->has('reviews.data', 0));
    $this->get(route('admin.data-reviews.index', ['status' => 'resolved']))
        ->assertInertia(fn ($page) => $page->has('reviews.data', 1));
});

it('keeps the person untouched on keep_existing and bumps the data version once', function () {
    $person = Person::factory()->create();
    $name = $person->full_name;
    $review = reviewFor($person, 'full_name', 'اسم آخر');
    $version = DataVersion::current();

    resolveReview($review, 'keep_existing')->assertRedirect();

    expect($person->fresh()->full_name)->toBe($name)
        ->and($review->fresh()->status)->toBe(DataReviewStatus::Resolved)
        // The review leaves the open-review list, so cached searches and the dashboard count must refresh.
        ->and(DataVersion::current())->toBe($version + 1);
});

it('marks a dismissed item as dismissed', function () {
    $review = reviewFor(null, 'full_name', 'اسم');

    resolveReview($review, 'dismissed')->assertRedirect();

    expect($review->fresh()->status)->toBe(DataReviewStatus::Dismissed)->and($review->fresh()->resolution)->toBe('dismissed');
});

it('lets an item without a person be dismissed only', function (string $resolution) {
    $review = reviewFor(null, 'full_name', 'اسم');

    resolveReview($review, $resolution, ['value' => 'قيمة'])->assertUnprocessable()->assertJsonValidationErrors('resolution');
    expect($review->fresh()->status)->toBe(DataReviewStatus::Open);
})->with(['keep_existing', 'use_incoming', 'manual_edit']);

it('rejects resolving an item that is already resolved', function () {
    $review = reviewFor(Person::factory()->create(), 'full_name', 'اسم');
    resolveReview($review, 'keep_existing')->assertRedirect();

    resolveReview($review, 'dismissed')->assertUnprocessable()
        ->assertJsonPath('errors.resolution.0', __('data_reviews.errors.already_closed'));
});

it('answers 404 for an item that does not exist', function () {
    $this->putJson(route('admin.data-reviews.resolve', 999999), ['resolution' => 'dismissed'])->assertNotFound();
});

it('applies a manual phone and national id after normalising them', function () {
    $person = Person::factory()->create();
    $phone = FakePhone::local();
    $id = FakeNationalId::withChecksum();

    resolveReview(reviewFor($person, 'phone_primary', null), 'manual_edit', ['value' => $phone])->assertRedirect();
    resolveReview(reviewFor($person, 'national_id', null, ['type' => DataReviewType::InvalidId]), 'manual_edit', ['value' => $id])->assertRedirect();

    expect($person->fresh()->phone_primary)->toBe($phone)->and($person->fresh()->national_id)->toBe($id);
});

it('rejects a manual national id that belongs to another person', function () {
    $other = Person::factory()->create();
    $review = reviewFor(Person::factory()->create(), 'national_id', null);
    $version = DataVersion::current();

    resolveReview($review, 'manual_edit', ['value' => $other->national_id])
        ->assertUnprocessable()->assertJsonPath('errors.value.0', __('person_update.national_id_taken'));

    expect($review->fresh()->status)->toBe(DataReviewStatus::Open)->and(DataVersion::current())->toBe($version);
});

it('rejects an invalid manual id, phone, gender and an empty name', function (string $field, string $value) {
    $review = reviewFor(Person::factory()->create(), $field, null);

    resolveReview($review, 'manual_edit', ['value' => $value])->assertUnprocessable()->assertJsonValidationErrors('value');
    expect($review->fresh()->status)->toBe(DataReviewStatus::Open);
})->with([
    'bad checksum' => ['national_id', '123456789'],
    'short id' => ['national_id', '1234'],
    'bad phone' => ['phone_primary', '0212345'],
    'bad gender' => ['gender', 'غير معروف'],
    'blank name' => ['full_name', '   '],
    'name over 190 characters' => ['full_name', str_repeat('ا', 191)],
]);

it('requires a value for a manual edit', function () {
    $review = reviewFor(Person::factory()->create(), 'full_name', 'اسم');

    resolveReview($review, 'manual_edit')->assertUnprocessable()->assertJsonValidationErrors('value');
});

it('refuses use_incoming when there is no incoming value or the field takes none', function (string $field, ?string $incoming) {
    $review = reviewFor(Person::factory()->create(), $field, $incoming);

    resolveReview($review, 'use_incoming')->assertUnprocessable();
    expect($review->fresh()->status)->toBe(DataReviewStatus::Open);
})->with([['full_name', null], ['org_task', 'مهمة'], ['committee', 'لجنة']]);

it('applies a governorate, sector and region by name inside their parents', function () {
    $governorate = Governorate::factory()->create(['name' => 'السهل']);
    $sector = Sector::factory()->create(['governorate_id' => $governorate->id, 'name' => 'الجرف']);
    $region = Region::factory()->create(['sector_id' => $sector->id, 'name' => 'الحصى']);
    $person = Person::factory()->create();

    resolveReview(reviewFor($person, 'governorate', 'السهل'), 'use_incoming')->assertRedirect();
    resolveReview(reviewFor($person, 'sector', 'الجرف'), 'use_incoming')->assertRedirect();
    resolveReview(reviewFor($person, 'region', 'الحصى'), 'use_incoming')->assertRedirect();

    expect($person->fresh()->only(['governorate_id', 'sector_id', 'region_id']))
        ->toBe(['governorate_id' => $governorate->id, 'sector_id' => $sector->id, 'region_id' => $region->id]);
});

it('rejects a sector name that sits under another governorate', function () {
    $own = Governorate::factory()->create();
    $other = Governorate::factory()->create();
    Sector::factory()->create(['governorate_id' => $other->id, 'name' => 'الشرق']);
    $person = Person::factory()->create(['governorate_id' => $own->id]);

    resolveReview(reviewFor($person, 'sector', 'الشرق'), 'use_incoming')
        ->assertUnprocessable()->assertJsonPath('errors.value.0', __('data_reviews.errors.lookup_not_found'));
});

it('rolls the person back when the item cannot be closed', function () {
    $person = Person::factory()->create();
    $name = $person->full_name;
    $review = reviewFor($person, 'full_name', 'اسم جديد');
    DataReview::updating(fn () => throw new RuntimeException('boom'));

    $this->withoutExceptionHandling();
    expect(fn () => resolveReview($review, 'use_incoming'))->toThrow(RuntimeException::class);

    expect($person->fresh()->full_name)->toBe($name)->and($review->fresh()->status)->toBe(DataReviewStatus::Open);
});

it('refuses to apply a value to a deleted person and leaves the item open', function (string $resolution) {
    $person = Person::factory()->create();
    $name = $person->full_name;
    $person->delete();
    $review = reviewFor($person, 'full_name', 'اسم جديد');

    resolveReview($review, $resolution, ['value' => 'اسم جديد'])
        ->assertUnprocessable()
        ->assertJsonPath('errors.resolution.0', __('data_reviews.errors.person_deleted'));

    expect($review->fresh()->status)->toBe(DataReviewStatus::Open)
        ->and(Person::withTrashed()->find($person->id)->full_name)->toBe($name);
})->with(['use_incoming', 'manual_edit']);

it('still lets the item of a deleted person be dismissed or kept as it is', function (string $resolution) {
    $person = Person::factory()->create();
    $person->delete();
    $review = reviewFor($person, 'full_name', 'اسم جديد');

    resolveReview($review, $resolution)->assertRedirect();

    expect($review->fresh()->status)->not->toBe(DataReviewStatus::Open);
})->with(['dismissed', 'keep_existing']);
