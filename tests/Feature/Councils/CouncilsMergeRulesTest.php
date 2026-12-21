<?php

use App\Enums\DataReviewType;
use App\Enums\IdStatus;
use App\Enums\RoleSource;
use App\Models\DataReview;
use App\Models\Governorate;
use App\Models\ImportRun;
use App\Models\Person;
use App\Models\PersonRole;
use App\Models\SourceRecord;
use App\Support\DataVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CouncilsListKit as Kit;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;

// The rules of the list without a governorate column: the block a row sits in, ids that cannot be trusted, repeated ids.
// Names are looked up through the FULLTEXT index, which sees committed rows only; CouncilsMergeSearchTest covers those.
uses(RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array']);
    $this->kit = new Kit;
    $this->plain = Kit::governorate('محافظة السهل');
    $this->hills = Kit::governorate('محافظة التلال');
});

afterEach(fn () => $this->kit->cleanup());

/** A registry person of a governorate, who anchors the block around his row. */
function blockAnchor(Governorate $governorate, string $name, ?string $id = null): array
{
    $id ??= FakeNationalId::withChecksum();

    return [Person::factory()->create(['full_name' => $name, 'national_id' => $id, 'governorate_id' => $governorate->id]), $id];
}

/** @return list<mixed> a row of a new person with a fresh valid id */
function newRow(int $serial, string $name, string $column = ''): array
{
    return Kit::row($serial, $name, FakeNationalId::withChecksum(), null, null, $column);
}

it('gives a new person the governorate of the block between two registry people of the same governorate', function () {
    [$first, $firstId] = blockAnchor($this->plain, 'أحمد سالم خليل البرغوثي');
    [$second, $secondId] = blockAnchor($this->plain, 'محمود ياسر عودة شاهين');
    $path = $this->kit->file([
        Kit::row(1, $first->full_name, $firstId, null),
        newRow(2, 'ليلى حسن أحمد النجار'),
        newRow(3, 'ياسر خالد منير قاسم'),
        Kit::row(4, $second->full_name, $secondId, null),
    ]);

    [, , $report] = $this->kit->run($path);

    expect(Person::query()->whereNull('national_id')->count())->toBe(0)
        ->and(Person::query()->where('full_name', 'ليلى حسن أحمد النجار')->value('governorate_id'))->toBe($this->plain->id)
        ->and(Person::query()->where('full_name', 'ياسر خالد منير قاسم')->value('governorate_id'))->toBe($this->plain->id)
        ->and($report['counters'])->toMatchArray(['people_created' => 2, 'governorate_by_block' => 2, 'governorate_by_column' => 0, 'governorate_unresolved' => 0, 'reviews_opened' => 0]);
});

it('uses the governorate column first when the file has it and it resolves', function () {
    [$first, $firstId] = blockAnchor($this->plain, 'أحمد سالم خليل البرغوثي');
    [$second, $secondId] = blockAnchor($this->plain, 'محمود ياسر عودة شاهين');
    $path = $this->kit->file([
        Kit::row(1, $first->full_name, $firstId, null),
        newRow(2, 'ليلى حسن أحمد النجار', 'محافظة التلال'),
        newRow(3, 'ياسر خالد منير قاسم', 'محافظة لا وجود لها'),
        Kit::row(4, $second->full_name, $secondId, null),
    ]);

    [, , $report] = $this->kit->run($path);

    expect(Person::query()->where('full_name', 'ليلى حسن أحمد النجار')->value('governorate_id'))->toBe($this->hills->id)
        ->and(Person::query()->where('full_name', 'ياسر خالد منير قاسم')->value('governorate_id'))->toBe($this->plain->id)
        ->and($report['counters'])->toMatchArray(['governorate_by_column' => 1, 'governorate_by_block' => 1]);
});

it('leaves the governorate empty and opens a review when the neighbours disagree or are missing', function () {
    [$first, $firstId] = blockAnchor($this->plain, 'أحمد سالم خليل البرغوثي');
    [$second, $secondId] = blockAnchor($this->hills, 'محمود ياسر عودة شاهين');
    $path = $this->kit->file([
        newRow(1, 'منى رامي زياد عودة'),
        Kit::row(2, $first->full_name, $firstId, null),
        newRow(3, 'ليلى حسن أحمد النجار', 'محافظة غير معروفة'),
        Kit::row(4, $second->full_name, $secondId, null),
    ]);

    [, , $report] = $this->kit->run($path);

    $person = Person::query()->where('full_name', 'ليلى حسن أحمد النجار')->firstOrFail();
    $review = DataReview::query()->where('person_id', $person->id)->firstOrFail();

    expect($person->governorate_id)->toBeNull()
        ->and(Person::query()->where('full_name', 'منى رامي زياد عودة')->value('governorate_id'))->toBeNull()
        ->and($review->type)->toBe(DataReviewType::LookupUnresolved)->and($review->field)->toBe('governorate')
        ->and($review->incoming_value)->toBe('محافظة غير معروفة')
        ->and($report['counters'])->toMatchArray(['people_created' => 2, 'governorate_unresolved' => 2, 'reviews_lookup_unresolved' => 2])
        ->and($report['problem_rows']['governorate_unresolved'])->toBe(['1', '3']);
});

it('creates a person with a bad or missing id without an id, keeps the raw text and opens a review', function () {
    [$first, $firstId] = blockAnchor($this->plain, 'أحمد سالم خليل البرغوثي');
    [$second, $secondId] = blockAnchor($this->plain, 'محمود ياسر عودة شاهين');
    $bad = FakeNationalId::withChecksum(false);
    $phone = FakePhone::local();
    $path = $this->kit->file([
        Kit::row(1, $first->full_name, $firstId, null),
        Kit::row(2, 'ليلى حسن أحمد النجار', $bad, $phone),
        ['3', 'ياسر خالد منير قاسم', null, null, null, ''],
        Kit::row(4, $second->full_name, $secondId, null),
    ]);

    [, , $report] = $this->kit->run($path);

    $invalid = Person::query()->where('full_name', 'ليلى حسن أحمد النجار')->firstOrFail();
    $missing = Person::query()->where('full_name', 'ياسر خالد منير قاسم')->firstOrFail();

    expect($invalid->national_id)->toBeNull()->and($invalid->national_id_raw)->toBe($bad)
        ->and($invalid->id_status)->toBe(IdStatus::InvalidChecksum)->and($invalid->phone_primary)->toBe($phone)
        ->and($invalid->governorate_id)->toBe($this->plain->id)
        ->and($missing->national_id)->toBeNull()->and($missing->national_id_raw)->toBeNull()->and($missing->id_status)->toBe(IdStatus::Missing)
        ->and(DataReview::query()->where('person_id', $invalid->id)->value('type'))->toBe(DataReviewType::InvalidId)
        ->and(DataReview::query()->where('person_id', $missing->id)->value('type'))->toBe(DataReviewType::MissingId)
        ->and(PersonRole::query()->whereIn('person_id', [$invalid->id, $missing->id])->where('source', RoleSource::Councils)->count())->toBe(2)
        ->and($report['counters'])->toMatchArray(['invalid_ids' => 1, 'missing_ids' => 1, 'created_without_id' => 2, 'reviews_invalid_id' => 1, 'reviews_missing_id' => 1])
        ->and($report['problem_rows']['created_without_id'])->toBe(['2', '3']);
});

it('keeps the registry person of a repeated id and sends the other names through the unusable-id path', function () {
    [$first, $firstId] = blockAnchor($this->plain, 'أحمد سالم خليل البرغوثي');
    [$owner, $ownerId] = blockAnchor($this->plain, 'محمود ياسر عودة شاهين');
    $path = $this->kit->file([
        Kit::row(1, $first->full_name, $firstId, null),
        Kit::row(2, 'ليلى حسن أحمد النجار', $ownerId, null),
        Kit::row(3, 'محمود ياسر سالم شاهين', $ownerId, FakePhone::local()),
        Kit::row(4, 'محمود ياسر سالم شاهين', $ownerId, null),
    ]);

    [, , $report] = $this->kit->run($path);

    $other = Person::query()->where('full_name', 'ليلى حسن أحمد النجار')->firstOrFail();

    expect($other->national_id)->toBeNull()->and($other->id_status)->toBe(IdStatus::InvalidFormat)
        ->and(DataReview::query()->where('person_id', $other->id)->value('type'))->toBe(DataReviewType::DuplicateIdDifferentName)
        ->and(Person::query()->where('national_id', $ownerId)->count())->toBe(1)
        ->and(PersonRole::query()->where('person_id', $owner->id)->count())->toBe(1)
        ->and($report['counters'])->toMatchArray(['duplicate_ids' => 2, 'created_without_id' => 1, 'reviews_duplicate_id' => 1])
        ->and($report['problem_rows']['duplicate_ids'])->toBe(['2', '4']);
});

it('sends every row of a repeated id the registry does not know through the unusable-id path', function () {
    $id = FakeNationalId::withChecksum();
    $path = $this->kit->file([
        Kit::row(1, 'ليلى حسن أحمد النجار', $id, null, null, 'محافظة السهل'),
        Kit::row(2, 'ياسر خالد منير قاسم', $id, null, null, 'محافظة السهل'),
        Kit::row(3, 'ياسر خالد منير قاسم', $id, null, null, 'محافظة السهل'),
    ]);

    [, , $report] = $this->kit->run($path);

    expect(Person::query()->whereNull('national_id')->count())->toBe(2)->and(Person::query()->where('national_id', $id)->count())->toBe(0)
        ->and(DataReview::query()->where('type', DataReviewType::DuplicateIdDifferentName->value)->count())->toBe(2)
        ->and($report['counters'])->toMatchArray(['people_created' => 2, 'duplicate_ids' => 3, 'reviews_duplicate_id' => 2]);
});

it('creates a new valid id even when its phone belongs to another person and opens no review', function () {
    $phone = FakePhone::local();
    Person::factory()->create(['full_name' => 'أحمد سالم خليل البرغوثي', 'phone_primary' => $phone]);
    $id = FakeNationalId::withChecksum();
    $path = $this->kit->file([Kit::row(1, 'ليلى حسن أحمد النجار', $id, $phone, null, 'محافظة السهل')]);

    [, , $report] = $this->kit->run($path);

    expect(Person::query()->where('national_id', $id)->value('phone_primary'))->toBe($phone)
        ->and(DataReview::count())->toBe(0)->and($report['counters']['reviews_opened'])->toBe(0);
});

it('changes nothing of an existing person whose governorate differs from the block and opens one review', function () {
    [$first, $firstId] = blockAnchor($this->plain, 'أحمد سالم خليل البرغوثي');
    [$second, $secondId] = blockAnchor($this->plain, 'محمود ياسر عودة شاهين');
    [$odd, $oddId] = blockAnchor($this->hills, 'خالد منير سامي قاسم');
    $phone = FakePhone::local();
    $path = $this->kit->file([
        Kit::row(1, $first->full_name, $firstId, null),
        Kit::row(2, $odd->full_name, $oddId, $phone),
        Kit::row(3, $second->full_name, $secondId, null),
    ]);

    [, , $report] = $this->kit->run($path);
    $this->kit->run($path);

    $review = DataReview::query()->firstOrFail();

    expect($odd->refresh()->governorate_id)->toBe($this->hills->id)->and($odd->phone_primary)->toBe($phone)
        ->and(DataReview::count())->toBe(1)
        ->and($review->type)->toBe(DataReviewType::GovernorateConflict)->and($review->person_id)->toBe($odd->id)
        ->and($review->existing_value)->toBe($this->hills->name)->and($review->incoming_value)->toBe($this->plain->name)
        ->and($report['counters'])->toMatchArray(['governorate_conflicts' => 1, 'reviews_governorate_conflict' => 1])
        ->and($report['problem_rows']['governorate_conflicts'])->toBe(['2']);
});

it('shows every path in the dry run, writes nothing, and a real run twice adds nothing the second time', function () {
    [$first, $firstId] = blockAnchor($this->plain, 'أحمد سالم خليل البرغوثي');
    [$second, $secondId] = blockAnchor($this->plain, 'محمود ياسر عودة شاهين');
    $path = $this->kit->file([
        Kit::row(1, $first->full_name, $firstId, null),
        newRow(2, 'ليلى حسن أحمد النجار'),
        Kit::row(3, 'ياسر خالد منير قاسم', FakeNationalId::withChecksum(false), null),
        ['4', 'منى رامي زياد عودة', null, null, null, ''],
        Kit::row(5, $second->full_name, $secondId, null),
    ]);
    $before = [Person::count(), PersonRole::count(), SourceRecord::count(), DataReview::count(), ImportRun::count(), Activity::query()->count()];

    [, $text, $dry] = $this->kit->run($path, ['--dry-run' => true]);

    expect($dry['counters'])->toMatchArray([
        'rows' => 5, 'valid_ids' => 3, 'invalid_ids' => 1, 'missing_ids' => 1, 'existing' => 2, 'new' => 1, 'people_created' => 3,
        'created_without_id' => 2, 'governorate_by_block' => 3, 'reviews_invalid_id' => 1, 'reviews_missing_id' => 1, 'roles_added' => 5,
    ])->and([Person::count(), PersonRole::count(), SourceRecord::count(), DataReview::count(), ImportRun::count(), Activity::query()->count()])->toBe($before);

    $this->kit->run($path);
    $after = [Person::count(), PersonRole::count(), SourceRecord::count(), DataReview::count(), ImportRun::count(), Activity::query()->count()];
    $version = DataVersion::current();

    [, , $again] = $this->kit->run($path);

    expect(Person::count())->toBe($before[0] + 3)
        ->and([Person::count(), PersonRole::count(), SourceRecord::count(), DataReview::count(), ImportRun::count(), Activity::query()->count()])->toBe($after)
        ->and(DataVersion::current())->toBe($version)
        ->and($again['counters'])->toMatchArray(['people_created' => 0, 'roles_added' => 0, 'records_written' => 0, 'reviews_opened' => 0]);
});
