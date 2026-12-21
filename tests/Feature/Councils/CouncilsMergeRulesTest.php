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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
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

// A name is looked up by an exact comparison on the column, not through the FULLTEXT index. The rows these tests create are
// not committed, so that index cannot see them: a person found here is found without it.
it('finds a person by exact name without the name index, a single word included', function () {
    $phone = FakePhone::local();
    $single = Person::factory()->create(['full_name' => 'منصور', 'phone_primary' => $phone, 'national_id' => FakeNationalId::withChecksum()]);
    $path = $this->kit->file([['1', 'منصور', null, (int) $phone, null, '']]);

    [, , $report] = $this->kit->run($path);

    expect(Person::count())->toBe(1)->and($report['counters'])->toMatchArray(['resolved_by_name' => 1, 'people_created' => 0])
        ->and(PersonRole::query()->where('person_id', $single->id)->count())->toBe(1);
});

it('never lets a bad-id row earlier in the file take the person whose own valid-id row comes later', function () {
    $phone = FakePhone::local();
    $owner = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'phone_primary' => $phone, 'national_id' => $id = FakeNationalId::withChecksum()]);
    $path = $this->kit->file([
        Kit::row(1, 'زياد محمود خالد الصفدي', FakeNationalId::withChecksum(false), $phone),
        Kit::row(2, 'زياد محمود خالد الصفدي', $id, null),
    ]);

    [, , $report] = $this->kit->run($path);

    expect(Person::count())->toBe(2)->and(Person::query()->whereNull('national_id')->count())->toBe(1)
        ->and($owner->refresh()->phone_primary)->toBe($phone)
        ->and($report['counters'])->toMatchArray(['resolved_by_name' => 0, 'people_created' => 1, 'existing' => 1]);
});

it('does not add an alternate name the cap of ten leaves out, in the audit or in the count', function () {
    $words = ['أول', 'ثاني', 'ثالث', 'رابع', 'خامس', 'سادس', 'سابع', 'ثامن', 'تاسع', 'عاشر'];
    $names = array_map(fn (string $word): string => 'سامي '.$word.' الحداد', $words);
    $id = FakeNationalId::withChecksum();
    $person = Person::factory()->create(['full_name' => 'سامي خالد منير الصفدي', 'national_id' => $id, 'other_names' => $names]);

    foreach ($names as $name) {
        SourceRecord::factory()->create(['person_id' => $person->id, 'raw_data' => ['الاسم' => $name]]);
    }

    $path = $this->kit->file([Kit::row(1, 'سامي حادي عشر الحداد', $id, null)]);

    [, , $report] = $this->kit->run($path);

    expect($report['counters']['names_added'])->toBe(0)->and($person->refresh()->other_names)->toBe($names)
        ->and(Activity::query()->where('subject_id', $person->id)->where('event', 'updated')->get()
            ->contains(fn (Activity $entry): bool => array_key_exists('other_names', $entry->attribute_changes['attributes'] ?? [])))->toBeFalse();
});

it('looks up more names than one statement holds', function () {
    $letters = mb_str_split('ابتجحخدرزسشصطعفقكلمن');
    $rows = [];

    foreach (range(0, 249) as $index) {
        $name = 'عمر '.$letters[$index % 20].$letters[intdiv($index, 20) % 20].'سام حسن';
        $phone = FakePhone::local();
        Person::factory()->create(['full_name' => $name, 'phone_primary' => $phone]);
        $rows[] = Kit::row($index + 1, $name, FakeNationalId::withChecksum(false), $phone);
    }

    [, , $report] = $this->kit->run($this->kit->file($rows));

    expect(Person::count())->toBe(250)->and($report['counters'])->toMatchArray(['resolved_by_name' => 250, 'people_created' => 0, 'roles_added' => 250]);
});

it('does not create the person again when the file is saved again with a changed row', function () {
    $first = $this->kit->file([['1', 'ليلى حسن أحمد النجار', null, null, 'خيمة 5', '']]);
    $again = $this->kit->file([['9', 'هدى سعاد رنا حمدان', null, null, null, ''], ['1', 'ليلى حسن أحمد النجار', null, null, 'خيمة 6', '']]);
    $this->kit->run($first);
    $count = Person::count();

    [, , $report] = $this->kit->run($again);

    expect($count)->toBe(1)->and(Person::count())->toBe(2)
        ->and($report['counters'])->toMatchArray(['people_created' => 1, 'existing' => 1])
        ->and(Person::query()->where('full_name', 'ليلى حسن أحمد النجار')->count())->toBe(1);
});

it('warns about a header that looks like the governorate and about extra sheets, and reads «المحافظة…» headers', function () {
    $header = ['الرقم', 'الإسم رباعي', 'رقم الهوية', 'رقم الجوال', 'مكان النزوح', 'ساكن في محافظة'];
    $looksLike = $this->kit->run($this->kit->file([], $header))[2];
    $exact = $this->kit->run($this->kit->file([], ['الرقم', 'الإسم رباعي', 'رقم الهوية', 'رقم الجوال', 'مكان النزوح', 'المحافظة العامة']))[2];

    expect($looksLike['warnings'])->toHaveCount(1)->and($exact['warnings'])->toBe([]);
});

it('prints and logs no name, id or phone when the run fails', function () {
    Log::spy();
    $armed = true;
    $id = FakeNationalId::withChecksum();
    $phone = FakePhone::local();
    Person::creating(function () use (&$armed, $id, $phone): void {
        if ($armed) {
            throw new QueryException('mysql', 'insert into persons values (?, ?, ?)', ['ليلى حسن', $id, $phone], new Exception('Duplicate entry '.$id));
        }
    });
    $path = $this->kit->file([Kit::row(1, 'ليلى حسن أحمد النجار', $id, $phone, null, 'محافظة السهل')]);

    try {
        $code = Artisan::call('persons:merge-list', ['file' => $path]);
        $output = Artisan::output();
    } finally {
        $armed = false;
    }

    expect($code)->toBe(1)->and($output)->toContain(QueryException::class)
        ->and($output)->not->toContain($id)->not->toContain(ltrim($phone, '0'))->not->toContain('ليلى')
        ->and(Person::count())->toBe(0);
    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []): bool => ! str_contains(json_encode($context, JSON_UNESCAPED_UNICODE), $id))->once();
});

/** A file of three rows: an anchor of each given governorate around one row with a bad id, holding the given name and phone. */
function aroundBadId(object $test, Governorate $above, Governorate $below, string $name, ?string $phone, ?string $id = null): string
{
    [$first, $firstId] = blockAnchor($above, 'أحمد سالم خليل البرغوثي');
    [$last, $lastId] = blockAnchor($below, 'محمود ياسر عودة شاهين');

    return $test->kit->file([
        Kit::row(1, $first->full_name, $firstId, null),
        Kit::row(2, $name, $id ?? FakeNationalId::withChecksum(false), $phone),
        Kit::row(3, $last->full_name, $lastId, null),
    ]);
}

it('ties an exact-name row with a bad id to the person whose governorate is the block governorate', function () {
    $person = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'governorate_id' => $this->plain->id, 'phone_primary' => FakePhone::local()]);
    $path = aroundBadId($this, $this->plain, $this->plain, $person->full_name, FakePhone::local());

    [, , $report] = $this->kit->run($path);

    expect(Person::query()->whereNull('national_id')->count())->toBe(0)->and(DataReview::count())->toBe(0)
        ->and(PersonRole::query()->where('person_id', $person->id)->count())->toBe(1)
        ->and($report['counters'])->toMatchArray(['resolved_by_name_governorate' => 1, 'resolved_by_name' => 0, 'people_created' => 0]);
});

it('ties an exact-name row at a boundary to the person whose governorate is either neighbour', function () {
    $person = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'governorate_id' => $this->hills->id, 'phone_primary' => FakePhone::local()]);
    $path = aroundBadId($this, $this->plain, $this->hills, $person->full_name, null);

    [, , $report] = $this->kit->run($path);

    expect(Person::query()->whereNull('national_id')->count())->toBe(0)
        ->and($report['counters'])->toMatchArray(['resolved_by_name_governorate' => 1, 'people_created' => 0]);
});

it('does not tie an exact-name row to a person of another governorate and opens a review instead', function () {
    $person = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'governorate_id' => $this->hills->id, 'phone_primary' => FakePhone::local()]);
    $path = aroundBadId($this, $this->plain, $this->plain, $person->full_name, FakePhone::local());

    [, , $report] = $this->kit->run($path);

    expect(Person::query()->whereNull('national_id')->count())->toBe(1)
        ->and(DataReview::query()->where('type', DataReviewType::InvalidId->value)->count())->toBe(1)
        ->and($report['counters'])->toMatchArray(['resolved_by_name_governorate' => 0, 'people_created' => 1]);
});

it('ties a row whose first and family name match one person and whose phone agrees, adding its spelling', function () {
    $phone = FakePhone::local();
    $person = Person::factory()->create(['full_name' => 'سامي خالد منير الصفدي', 'phone_primary' => null, 'phone_secondary' => $phone, 'national_id' => FakeNationalId::withChecksum()]);
    $path = $this->kit->file([Kit::row(1, 'سامي خالد الصفدي', FakeNationalId::withChecksum(false), $phone)]);

    [, , $report] = $this->kit->run($path);

    expect(Person::count())->toBe(1)->and($person->refresh()->other_names)->toBe(['سامي خالد الصفدي'])
        ->and($report['counters'])->toMatchArray(['resolved_by_family_name' => 1, 'people_created' => 0, 'existing' => 1]);
});

it('ties a row whose first and family name match one person and whose id is within two edits', function () {
    $id = FakeNationalId::withChecksum();
    $person = Person::factory()->create(['full_name' => 'سامي خالد منير الصفدي', 'national_id' => $id, 'phone_primary' => FakePhone::local()]);
    $near = substr($id, 0, 8).((int) $id[8] + 1) % 10;
    $path = $this->kit->file([Kit::row(1, 'سامي خالد الصفدي', $near, null)]);

    [, , $report] = $this->kit->run($path);

    expect(Person::count())->toBe(1)->and($person->refresh()->other_names)->toBe(['سامي خالد الصفدي'])
        ->and($report['counters'])->toMatchArray(['resolved_by_family_name' => 1, 'people_created' => 0]);
});

it('does not tie a first and family name row when two people qualify and opens a review', function () {
    $phone = FakePhone::local();
    Person::factory()->create(['full_name' => 'سامي خالد منير الصفدي', 'phone_primary' => $phone]);
    Person::factory()->create(['full_name' => 'سامي علي يوسف الصفدي', 'phone_primary' => $phone]);
    $path = $this->kit->file([Kit::row(1, 'سامي خالد الصفدي', FakeNationalId::withChecksum(false), $phone)]);

    [, , $report] = $this->kit->run($path);

    expect(Person::count())->toBe(3)->and(Person::query()->whereNull('national_id')->count())->toBe(1)
        ->and(DataReview::query()->where('type', DataReviewType::InvalidId->value)->count())->toBe(1)
        ->and($report['counters'])->toMatchArray(['resolved_by_family_name' => 0, 'people_created' => 1]);
});

it('shows both new resolve counters in the dry run output', function () {
    $path = $this->kit->file([]);
    $json = $this->kit->run($path, ['--dry-run' => true])[2];
    Artisan::call('persons:merge-list', ['file' => $path, '--dry-run' => true]);
    $text = Artisan::output();

    expect($json['counters'])->toHaveKeys(['resolved_by_name_governorate', 'resolved_by_family_name'])
        ->and($text)->toContain('منهم وُجدوا بالاسم والمحافظة')->toContain('منهم وُجدوا بالاسم الأول والعائلة');
});

it('keeps the governorate rule from taking a person the exact-name rule has already tied to another row', function () {
    $phone = FakePhone::local();
    $person = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'governorate_id' => $this->plain->id, 'phone_primary' => $phone]);
    [$first, $firstId] = blockAnchor($this->plain, 'أحمد سالم خليل البرغوثي');
    [$last, $lastId] = blockAnchor($this->plain, 'محمود ياسر عودة شاهين');
    $path = $this->kit->file([
        Kit::row(1, $first->full_name, $firstId, null),
        Kit::row(2, $person->full_name, FakeNationalId::withChecksum(false), FakePhone::local()),
        Kit::row(3, $last->full_name, $lastId, null),
        Kit::row(4, $person->full_name, FakeNationalId::withChecksum(false), $phone),
    ]);

    [, , $report] = $this->kit->run($path);

    expect(Person::query()->whereNull('national_id')->count())->toBe(1)->and(SourceRecord::count())->toBe(4)
        ->and(PersonRole::query()->where('person_id', $person->id)->count())->toBe(1)
        ->and($report['counters'])->toMatchArray(['resolved_by_name' => 1, 'resolved_by_name_governorate' => 0, 'same_person_rows' => 0, 'people_created' => 1]);
});

it('never drops a row that ties to a person an earlier row already has: it is counted, listed and reviewed', function () {
    $phone = FakePhone::local();
    $person = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'phone_primary' => $phone]);
    $path = $this->kit->file([
        Kit::row(1, $person->full_name, FakeNationalId::withChecksum(false), $phone),
        Kit::row(2, $person->full_name, FakeNationalId::withChecksum(false), $phone),
    ]);

    [, , $report] = $this->kit->run($path);

    expect(Person::count())->toBe(1)->and(SourceRecord::query()->where('person_id', $person->id)->count())->toBe(2)
        ->and(DataReview::query()->where('person_id', $person->id)->where('type', DataReviewType::NameConflict->value)->count())->toBe(1)
        ->and($report['problem_rows']['same_person_rows'])->toBe(['2'])
        ->and($report['counters'])->toMatchArray(['same_person_rows' => 1, 'reviews_name_conflict' => 1]);
});

it('does not tie a row to a name two live people hold when one of them is reserved by a valid id', function () {
    $phone = FakePhone::local();
    $reserved = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'national_id' => $id = FakeNationalId::withChecksum()]);
    $other = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'phone_primary' => $phone]);
    $path = $this->kit->file([
        Kit::row(1, $reserved->full_name, $id, null),
        Kit::row(2, $reserved->full_name, FakeNationalId::withChecksum(false), $phone),
    ]);

    [, , $report] = $this->kit->run($path);

    expect(PersonRole::query()->where('person_id', $other->id)->count())->toBe(0)->and(Person::query()->whereNull('national_id')->count())->toBe(1)
        ->and(DataReview::query()->where('type', DataReviewType::InvalidId->value)->count())->toBe(1)
        ->and($report['counters'])->toMatchArray(['resolved_by_name' => 0, 'people_created' => 1]);
});

it('does not let a repeated-id row that goes through the name rules anchor a block by its id', function () {
    [$first, $firstId] = blockAnchor($this->plain, 'أحمد سالم خليل البرغوثي');
    [$last, $lastId] = blockAnchor($this->plain, 'محمود ياسر عودة شاهين');
    [$owner, $ownerId] = blockAnchor($this->hills, 'خالد منير سامي قاسم');
    $path = $this->kit->file([
        Kit::row(1, $first->full_name, $firstId, null),
        Kit::row(2, 'ليلى حسن أحمد النجار', $ownerId, null),
        newRow(3, 'ياسر خالد منير قاسم'),
        Kit::row(4, $last->full_name, $lastId, null),
        Kit::row(5, $owner->full_name, $ownerId, null),
    ]);

    [, , $report] = $this->kit->run($path);

    expect(Person::query()->where('full_name', 'ياسر خالد منير قاسم')->value('governorate_id'))->toBe($this->plain->id)
        ->and($report['counters']['governorate_unresolved'])->toBe(0);
});

it('writes nothing the second time for a person the governorate rule tied, not even a run', function () {
    $person = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'governorate_id' => $this->plain->id, 'phone_primary' => FakePhone::local()]);
    $path = aroundBadId($this, $this->plain, $this->plain, $person->full_name, null);
    $this->kit->run($path);
    $runs = ImportRun::count();
    $reviews = DataReview::count();
    $version = DataVersion::current();

    [, , $report] = $this->kit->run($path);

    expect(ImportRun::count())->toBe($runs)->and(DataReview::count())->toBe($reviews)->and(DataVersion::current())->toBe($version)
        ->and(SourceRecord::query()->where('person_id', $person->id)->first()->raw_data)->toHaveKey('resolved_by', 'governorate')
        ->and($report['counters'])->toMatchArray(['people_created' => 0, 'roles_added' => 0, 'records_written' => 0, 'reviews_opened' => 0]);
});

it('counts a spelling the cap leaves out and writes nothing for it the second time', function () {
    $words = ['أول', 'ثاني', 'ثالث', 'رابع', 'خامس', 'سادس', 'سابع', 'ثامن', 'تاسع', 'عاشر'];
    $names = array_map(fn (string $word): string => 'سامي '.$word.' الحداد', $words);
    $id = FakeNationalId::withChecksum();
    $person = Person::factory()->create(['full_name' => 'سامي خالد منير الصفدي', 'national_id' => $id, 'other_names' => $names]);

    foreach ($names as $name) {
        SourceRecord::factory()->create(['person_id' => $person->id, 'raw_data' => ['الاسم' => $name]]);
    }

    $path = $this->kit->file([Kit::row(1, 'سامي حادي عشر الحداد', $id, null)]);
    $this->kit->run($path);
    $runs = ImportRun::count();
    $version = DataVersion::current();

    [, , $report] = $this->kit->run($path);

    expect(ImportRun::count())->toBe($runs)->and(DataVersion::current())->toBe($version)
        ->and($report['counters'])->toMatchArray(['names_cap_full' => 1, 'names_added' => 0, 'records_written' => 0]);
});
