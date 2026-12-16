<?php

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\Person;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\CommittedData;
use Tests\Support\FakeViteManifest;

// InnoDB FULLTEXT only sees committed rows, so the name searches cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

afterAll(fn () => CommittedData::purge());

beforeEach(function () {
    CommittedData::track();
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(fn () => FakeViteManifest::remove());

function studyLister(string ...$extra): User
{
    $user = User::factory()->create();

    foreach (['case_studies.view', ...$extra] as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

/** @param  array<string, mixed>  $study */
function personWithStudy(string $name, array $study = []): CaseStudy
{
    $person = Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);

    return CaseStudy::factory()->create(['person_id' => $person->id, ...$study])->setRelation('person', $person);
}

/**
 * @param  array<string, mixed>  $query
 * @return list<int>
 */
function foundIds(User $user, array $query): array
{
    $ids = [];
    test()->actingAs($user)->get(route('case-studies.index', $query))->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids) {
            $ids = array_column($page->toArray()['props']['studies']['data'], 'id');
        });

    return $ids;
}

it('finds a study by the name in any word order, with hamza and taa marbuta folded', function () {
    $target = personWithStudy('إبراهيم سامر المثالية');
    personWithStudy('خالد يوسف الفرضي');

    $user = studyLister();

    expect(foundIds($user, ['search' => 'المثاليه سامر']))->toBe([$target->id])
        ->and(foundIds($user, ['search' => 'ابراهيم المثالية']))->toBe([$target->id])
        ->and(foundIds($user, ['search' => 'سامر']))->toBe([$target->id]);
});

it('finds a study by the national id, also typed with Arabic-Indic digits', function () {
    $target = personWithStudy('سلمى نور الوهمية');
    personWithStudy('هدى رامي التجريبي');
    $arabicDigits = strtr($target->person->national_id, array_combine(range(0, 9), ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']));

    $user = studyLister();

    expect(foundIds($user, ['search' => $target->person->national_id]))->toBe([$target->id])
        ->and(foundIds($user, ['search' => $arabicDigits]))->toBe([$target->id]);
});

it('combines with the status and governorate filters and keeps the total of the match', function () {
    $governorate = Governorate::factory()->create(['name' => 'محافظة السهل']);
    $target = personWithStudy('ليث كمال الرمزي', ['status' => CaseStudyStatus::Pending, 'governorate_id' => $governorate->id]);
    personWithStudy('ليث كمال الرمزي الآخر', ['status' => CaseStudyStatus::Pending]);
    personWithStudy('ليث كمال الثالث', ['status' => CaseStudyStatus::Pending, 'governorate_id' => $governorate->id]);
    personWithStudy('سامي نادر البعيد', ['status' => CaseStudyStatus::Pending, 'governorate_id' => $governorate->id]);

    $this->actingAs(studyLister())
        ->get(route('case-studies.index', ['search' => 'ليث كمال', 'status' => 'pending', 'governorate_id' => $governorate->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('studies.total', 2)
            ->where('filters.search', 'ليث كمال')
            ->where('searchError', null));

    expect(foundIds(studyLister(), ['search' => 'ليث الرمزي', 'status' => 'pending', 'governorate_id' => $governorate->id]))->toBe([$target->id]);
});

it('pages and sorts the matches', function () {
    foreach (range(1, 26) as $number) {
        personWithStudy("عائلة المطابقة رقم{$number}", ['letter_date' => '2026-05-'.sprintf('%02d', $number)]);
    }
    personWithStudy('اسم آخر مختلف');
    $user = studyLister();

    $this->actingAs($user)->get(route('case-studies.index', ['search' => 'المطابقة', 'per_page' => 25, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->where('studies.total', 26)->has('studies.data', 1)->where('studies.page', 2));

    $oldestFirst = foundIds($user, ['search' => 'المطابقة', 'sort' => 'letter_date', 'dir' => 'asc']);
    $newestFirst = foundIds($user, ['search' => 'المطابقة', 'sort' => 'letter_date', 'dir' => 'desc']);

    expect($oldestFirst)->toHaveCount(26)->and(array_reverse($newestFirst))->toBe($oldestFirst);
});

it('still finds the study of a person deleted later, as the list still shows them', function () {
    $study = personWithStudy('نادر سليم الخيالي', ['status' => CaseStudyStatus::Disbursed]);
    $nationalId = $study->person->national_id;
    Person::query()->whereKey($study->person_id)->delete();

    $user = studyLister();

    expect(foundIds($user, ['search' => 'نادر الخيالي']))->toBe([$study->id])
        ->and(foundIds($user, ['search' => $nationalId]))->toBe([$study->id]);
});

it('answers a name nobody has with an empty list', function () {
    personWithStudy('دعاء فؤاد المفترضة');

    $this->actingAs(studyLister())->get(route('case-studies.index', ['search' => 'غائب تماما']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('studies.total', 0)->has('studies.data', 0)->where('searchError', null));
});

it('answers 200 with a message and an empty list for text that cannot be searched', function (string $text) {
    personWithStudy('عمر زياد التقديري');

    $this->actingAs(studyLister())->get(route('case-studies.index', ['search' => $text]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('studies.total', 0)
            ->where('searchError', 'أدخل اسماً من حرفين على الأقل أو 3 أرقام على الأقل من رقم الهوية (حتى 12 رقماً).'));
})->with([
    'one letter' => 'ع',
    'short number' => '12',
    'too long number' => '1234567890123',
    'ten digits' => '0599123456', // @fake-pii
]);

it('ignores a blank box', function () {
    personWithStudy('ريم باسل الافتراضي');

    $this->actingAs(studyLister())->get(route('case-studies.index', ['search' => '   ']))
        ->assertInertia(fn (Assert $page) => $page->where('studies.total', 1)->where('searchError', null)->where('filters', []));
});

it('exports the matching studies only and keeps the searched text out of the audit entry', function () {
    personWithStudy('منير حاتم المكرر');
    personWithStudy('سهى جابر الناقصة');
    $user = studyLister('case_studies.export');

    $response = $this->actingAs($user)->get(route('case-studies.export', ['search' => 'منير المكرر']));
    $response->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->latest('id')->first();
    expect($entry->properties['rows'])->toBe(1)
        ->and($entry->properties['filter_keys'])->toBe(['search'])
        ->and(json_encode($entry->properties))->not->toContain('منير');
});

it('refuses to export text that cannot be searched', function () {
    $this->actingAs(studyLister('case_studies.export'))
        ->from(route('case-studies.index'))
        ->get(route('case-studies.export', ['search' => 'ع']))
        ->assertSessionHasErrors('search');
});
