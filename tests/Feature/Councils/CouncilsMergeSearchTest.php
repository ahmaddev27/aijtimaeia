<?php

use App\Enums\DataReviewType;
use App\Models\DataReview;
use App\Models\Person;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\CommittedData;
use Tests\Support\CouncilsListKit as Kit;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;
use Tests\Support\NameSearchProbe;

// InnoDB FULLTEXT only sees committed rows, so these tests commit and search through the app, which reads rows (#385).
uses(DatabaseTruncation::class);

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
    config(['cache.default' => 'array']);
    $this->kit = new Kit;
});

afterEach(function () {
    $this->kit->cleanup();
    FakeViteManifest::remove();
});

afterAll(fn () => CommittedData::purge());

it('keeps every person findable by the registry name and by the file spelling after one run changes many', function () {
    $people = [];
    $rows = [];

    foreach (range(0, 5) as $index) {
        $id = FakeNationalId::withChecksum();
        $people[] = Person::factory()->create(['full_name' => NameSearchProbe::approvedName($index), 'national_id' => $id]);
        $rows[] = Kit::row($index + 1, NameSearchProbe::otherSpelling($index), $id, null);
    }

    [$code, , $report] = $this->kit->run($this->kit->file($rows));

    expect($code)->toBe(0)->and($report['counters']['names_added'])->toBe(6);
    NameSearchProbe::assertEveryoneFound($this, $people);
});

it('opens a name review for a new person whose exact name already belongs to another person', function () {
    Kit::governorate('محافظة السهل');
    $name = 'زياد محمود خالد الصفدي';
    $owner = Person::factory()->create(['full_name' => $name]);
    $id = FakeNationalId::withChecksum();
    $path = $this->kit->file([Kit::row(1, 'زياد محمود خالد الصفدي', $id, null, null, 'محافظة السهل')]);

    [, , $report] = $this->kit->run($path);

    $person = Person::query()->where('national_id', $id)->firstOrFail();
    $review = DataReview::query()->firstOrFail();

    expect($report['counters']['reviews_opened'])->toBe(1)
        ->and($review->type)->toBe(DataReviewType::NameConflict)->and($review->person_id)->toBe($person->id)
        ->and($review->existing_value)->toBe($owner->full_name)
        ->and($review->incoming_value)->toBe($name)
        ->and(ArabicNormalizer::forSearch($person->full_name))->toBe($owner->search_name);
});

it('treats a row with an unusable id as the registry person when the exact name and the phone agree', function () {
    $phone = FakePhone::local();
    $person = Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'national_id' => FakeNationalId::withChecksum(), 'phone_primary' => null, 'phone_secondary' => $phone]);
    $path = $this->kit->file([['1', 'زياد محمود خالد الصفدي', null, (int) $phone, null, '']]);

    [, , $report] = $this->kit->run($path);

    expect(Person::count())->toBe(1)->and(DataReview::count())->toBe(0)
        ->and($person->refresh()->phone_primary)->toBe($phone)
        ->and($report['counters'])->toMatchArray(['missing_ids' => 1, 'resolved_by_name' => 1, 'existing' => 1, 'people_created' => 0, 'roles_added' => 1]);
});

it('treats a row with a bad id as the registry person when the exact name matches and the id is within two edits', function () {
    $id = FakeNationalId::withChecksum();
    Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'national_id' => $id, 'phone_primary' => FakePhone::local()]);
    $near = substr($id, 0, 8).((int) $id[8] + 1) % 10;
    $path = $this->kit->file([Kit::row(1, 'زياد محمود خالد الصفدي', $near, FakePhone::local())]);

    [, , $report] = $this->kit->run($path);

    expect(Person::count())->toBe(1)->and($report['counters'])->toMatchArray(['invalid_ids' => 1, 'resolved_by_name' => 1, 'people_created' => 0]);
});

it('creates the person when the name is held by several people or neither the phone nor the id agrees', function () {
    Person::factory()->create(['full_name' => 'زياد محمود خالد الصفدي', 'phone_primary' => FakePhone::local()]);
    Person::factory()->count(2)->create(['full_name' => 'هدى سعاد رنا حمدان']);
    $path = $this->kit->file([
        Kit::row(1, 'زياد محمود خالد الصفدي', FakeNationalId::withChecksum(false), FakePhone::local()),
        ['2', 'هدى سعاد رنا حمدان', null, null, null, ''],
    ]);

    [, , $report] = $this->kit->run($path);

    $types = DataReview::query()->orderBy('id')->pluck('type')->map(fn (DataReviewType $type): string => $type->value)->all();

    expect(Person::whereNull('national_id')->count())->toBe(2)->and($report['counters'])->toMatchArray(['resolved_by_name' => 0, 'created_without_id' => 2])
        ->and($types)->toContain('invalid_id', 'missing_id', 'name_conflict');
});

it('does not create the person it made for a row without an id again on the second run', function () {
    $path = $this->kit->file([['1', 'ليلى حسن أحمد النجار', null, null, null, '']]);
    $this->kit->run($path);
    $count = Person::count();

    [, , $report] = $this->kit->run($path);

    expect(Person::count())->toBe($count)->and($report['counters'])->toMatchArray(['people_created' => 0, 'resolved_by_name' => 0, 'records_written' => 0]);
});
