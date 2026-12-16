<?php

use App\Models\CaseStudy;
use App\Models\Committee;
use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Person;
use App\Models\Region;
use App\Models\Sector;
use App\Models\User;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(LookupMapCache::class)->forgetAll();
    RateLimiter::clear('export');
});

function sheetUser(array $permissions = ['case_studies.view', 'case_studies.export']): User
{
    $user = User::factory()->create();

    foreach ($permissions as $permission) {
        Permission::findOrCreate($permission, 'web');
        $user->givePermissionTo($permission);
    }

    return $user;
}

/** @return list<list<mixed>> */
function sheetRowsOf(string $xlsx): array
{
    $path = tempnam(sys_get_temp_dir(), 'cs');
    file_put_contents($path, $xlsx);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
        break;
    }
    $reader->close();
    unlink($path);

    return $rows;
}

/** @return list<list<mixed>> the data rows of the sheet, header excluded */
function sheetFor(User $user, array $query): array
{
    $response = test()->actingAs($user)->get(route('exports.download', ['type' => 'case_study_contact_sheet'] + $query));
    $response->assertOk();

    return array_slice(sheetRowsOf($response->streamedContent()), 1);
}

it('writes the twelve headings in order and nothing else, one row per study', function () {
    $person = Person::factory()->create(['full_name' => 'اسم كشف تجريبي']);
    CaseStudy::factory()->count(2)->create(['person_id' => $person->id, 'letter_date' => '2025-01-10', 'amount' => 98765, 'currency' => 'ILS', 'sender_name' => 'جهة الكشف']);
    $user = sheetUser();

    $response = $this->actingAs($user)->get(route('exports.download', ['type' => 'case_study_contact_sheet', 'month' => '2025-01']));
    $rows = sheetRowsOf($response->streamedContent());

    expect($rows[0])->toEqual(['الاسم', 'رقم الهوية', 'رقم الجوال', 'المحافظة', 'القاطع', 'المنطقة', 'المهمة', 'المبلغ', 'العملة', 'اليوم', 'التاريخ', 'الجهة المرسلة'])
        ->and($rows)->toHaveCount(3)
        ->and($rows[1])->toEqual(['اسم كشف تجريبي', $person->national_id, $person->phone_primary, null, null, null, null, 98765, 'شيكل', 'الجمعة', '10-01-2025', 'جهة الكشف'])
        ->and($rows[1])->toHaveCount(12);
    $response->assertHeader('Cache-Control', 'no-store, private');
});

it('keeps the leading zero of the ID and the phone as text', function () {
    $person = Person::factory()->create(['national_id' => '012345678', 'phone_primary' => '0591234567']); // @fake-pii
    CaseStudy::factory()->create(['person_id' => $person->id, 'letter_date' => '2025-01-10']);

    $rows = sheetFor(sheetUser(), ['month' => '2025-01']);

    expect($rows[0][1])->toBe('012345678')->and($rows[0][2])->toBe('0591234567'); // @fake-pii
});

it('falls back to the raw ID and the secondary phone', function () {
    $person = Person::factory()->create(['national_id' => null, 'national_id_raw' => 'raw-77', 'phone_primary' => null, 'phone_secondary' => '0561112233']); // @fake-pii
    CaseStudy::factory()->create(['person_id' => $person->id, 'letter_date' => '2025-01-10']);

    $rows = sheetFor(sheetUser(), ['month' => '2025-01']);

    expect($rows[0][1])->toBe('raw-77')->and($rows[0][2])->toBe('0561112233'); // @fake-pii
});

it('still lists the study of a deleted person', function () {
    $person = Person::factory()->create(['full_name' => 'اسم محذوف تجريبي']);
    CaseStudy::factory()->create(['person_id' => $person->id, 'letter_date' => '2025-01-10']);
    $person->delete();

    expect(sheetFor(sheetUser(), ['month' => '2025-01'])[0][0])->toBe('اسم محذوف تجريبي');
});

it('writes the governorate, sector, region and task after the phone: the study own values first, the person otherwise', function () {
    $studyGovernorate = Governorate::factory()->create();
    $home = Governorate::factory()->create();
    $sector = Sector::factory()->create(['governorate_id' => $home->id]);
    $region = Region::factory()->create(['sector_id' => $sector->id]);
    $task = OrgTask::factory()->create();
    $person = Person::factory()->create([
        'governorate_id' => $home->id, 'sector_id' => $sector->id, 'region_id' => $region->id, 'org_task_id' => $task->id,
    ]);
    $bare = Person::factory()->create();
    CaseStudy::factory()->create(['person_id' => $person->id, 'letter_date' => '2025-01-10', 'governorate_id' => $studyGovernorate->id, 'task_title' => 'مهمة الدراسة', 'sender_name' => 'a']);
    CaseStudy::factory()->create(['person_id' => $person->id, 'letter_date' => '2025-01-11', 'sender_name' => 'b']);
    CaseStudy::factory()->create(['person_id' => $bare->id, 'letter_date' => '2025-01-12', 'sender_name' => 'c']);

    $rows = collect(sheetFor(sheetUser(), ['month' => '2025-01']))->keyBy(11);

    expect(array_slice($rows['a'], 3, 4))->toBe([$studyGovernorate->name, $sector->name, $region->name, 'مهمة الدراسة'])
        ->and(array_slice($rows['b'], 3, 4))->toBe([$home->name, $sector->name, $region->name, $task->name])
        ->and(array_slice($rows['c'], 3, 4))->toBe([null, null, null, null]);
});

it('still writes the structure of a deleted person', function () {
    $sector = Sector::factory()->create();
    $person = Person::factory()->create(['sector_id' => $sector->id]);
    CaseStudy::factory()->create(['person_id' => $person->id, 'letter_date' => '2025-01-10']);
    $person->delete();

    expect(sheetFor(sheetUser(), ['month' => '2025-01'])[0][4])->toBe($sector->name);
});

it('writes the amount as a number with its own currency, never summed', function () {
    CaseStudy::factory()->create(['letter_date' => '2025-01-10', 'amount' => 150.5, 'currency' => 'USD', 'sender_name' => 'usd']);
    CaseStudy::factory()->create(['letter_date' => '2025-01-10', 'amount' => 400, 'currency' => 'ILS', 'sender_name' => 'ils']);
    CaseStudy::factory()->create(['letter_date' => '2025-01-10', 'sender_name' => 'none']);

    $rows = collect(sheetFor(sheetUser(), ['month' => '2025-01']))->keyBy(11);

    expect($rows)->toHaveCount(3)
        ->and(array_slice($rows['usd'], 7, 2))->toEqual([150.5, 'دولار'])
        ->and(array_slice($rows['ils'], 7, 2))->toEqual([400, 'شيكل'])
        ->and(array_slice($rows['none'], 7, 2))->toBe([null, null]);
});

it('reads the weekday and date from the date that puts the study in the month', function () {
    // The business zone is UTC+2 in January: 22:30 UTC on the 14th is 00:30 of the 15th.
    CaseStudy::factory()->disbursed()->create(['disbursed_at' => '2025-01-14 22:30:00', 'letter_date' => '2024-12-01', 'sender_name' => 'd']);
    CaseStudy::factory()->rejected()->create(['rejected_at' => '2025-01-20 10:00:00', 'letter_date' => '2024-12-02', 'sender_name' => 'r']);
    CaseStudy::factory()->create(['letter_date' => '2025-01-26', 'sender_name' => 'p']);

    $disbursed = sheetFor(sheetUser(), ['month' => '2025-01', 'status' => 'disbursed']);
    $rejected = sheetFor(sheetUser(), ['month' => '2025-01', 'status' => 'rejected']);
    $pending = sheetFor(sheetUser(), ['month' => '2025-01']);

    expect(array_slice($disbursed[0], 9, 2))->toBe(['الأربعاء', '15-01-2025'])
        ->and(array_slice($rejected[0], 9, 2))->toBe(['الاثنين', '20-01-2025'])
        ->and(array_slice($pending[0], 9, 2))->toBe(['الأحد', '26-01-2025']);
});

it('puts the letter date on the first and last day of the month in its month', function () {
    foreach (['2024-12-31', '2025-01-01', '2025-01-31', '2025-02-01'] as $day) {
        CaseStudy::factory()->create(['letter_date' => $day, 'sender_name' => $day]);
    }

    $senders = collect(sheetFor(sheetUser(), ['month' => '2025-01']))->pluck(11)->sort()->values()->all();

    expect($senders)->toBe(['2025-01-01', '2025-01-31']);
});

it('cuts a disbursed month at business-day midnight', function () {
    // The business zone is UTC+2 in January: 22:00 UTC is the first minute of the day after.
    $moments = ['2024-12-31 21:59:59' => 'before', '2024-12-31 22:00:00' => 'first', '2025-01-31 21:59:59' => 'last', '2025-01-31 22:00:00' => 'after'];
    foreach ($moments as $utc => $name) {
        CaseStudy::factory()->disbursed()->create(['disbursed_at' => $utc, 'letter_date' => '2020-05-05', 'sender_name' => $name]);
    }

    $senders = collect(sheetFor(sheetUser(), ['month' => '2025-01', 'status' => 'disbursed']))->pluck(11)->sort()->values()->all();

    expect($senders)->toBe(['first', 'last']);
});

it('reads the rejection date for a rejected month and ignores the letter date', function () {
    CaseStudy::factory()->rejected()->create(['rejected_at' => '2025-01-15 10:00:00', 'letter_date' => '2020-05-05', 'sender_name' => 'in']);
    CaseStudy::factory()->rejected()->create(['rejected_at' => '2025-03-15 10:00:00', 'letter_date' => '2025-01-15', 'sender_name' => 'out']);

    expect(collect(sheetFor(sheetUser(), ['month' => '2025-01', 'status' => 'rejected']))->pluck(11)->all())->toBe(['in']);
});

it('reads the letter date for pending studies and for no status', function () {
    CaseStudy::factory()->create(['letter_date' => '2025-01-15', 'sender_name' => 'pending-in']);
    CaseStudy::factory()->disbursed()->create(['letter_date' => '2025-01-16', 'disbursed_at' => '2025-06-01 10:00:00', 'sender_name' => 'disbursed-by-letter']);

    $pending = sheetFor(sheetUser(), ['month' => '2025-01', 'status' => 'pending']);
    $all = sheetFor(sheetUser(), ['month' => '2025-01']);

    expect(collect($pending)->pluck(11)->all())->toBe(['pending-in'])
        ->and(collect($all)->pluck(11)->sort()->values()->all())->toBe(['disbursed-by-letter', 'pending-in']);
});

it('filters by governorate and by sender', function () {
    $governorate = Governorate::factory()->create();
    $committee = Committee::factory()->create();
    CaseStudy::factory()->create(['letter_date' => '2025-01-10', 'governorate_id' => $governorate->id, 'sender_type' => 'committee', 'sender_committee_id' => $committee->id, 'sender_name' => 'match']);
    CaseStudy::factory()->create(['letter_date' => '2025-01-10', 'governorate_id' => $governorate->id, 'sender_type' => 'other', 'sender_name' => 'other-sender']);
    CaseStudy::factory()->create(['letter_date' => '2025-01-10', 'sender_name' => 'no-governorate']);

    $byGovernorate = sheetFor(sheetUser(), ['month' => '2025-01', 'governorate_id' => $governorate->id]);
    $byCommittee = sheetFor(sheetUser(), ['month' => '2025-01', 'sender' => (string) $committee->id]);
    $byOther = sheetFor(sheetUser(), ['month' => '2025-01', 'sender' => 'other']);

    expect($byGovernorate)->toHaveCount(2)
        ->and(collect($byCommittee)->pluck(11)->all())->toBe(['match'])
        ->and(collect($byOther)->pluck(11)->all())->toBe(['other-sender']);
});

it('answers 403 for a user missing either permission', function (array $permissions) {
    $this->actingAs(sheetUser($permissions))
        ->get(route('exports.download', ['type' => 'case_study_contact_sheet', 'month' => '2025-01']))
        ->assertForbidden();
})->with([
    'no export' => [['case_studies.view']],
    'no view' => [['case_studies.export']],
]);

it('answers 422 for a missing, malformed, too early or future month', function (?string $month) {
    $query = ['type' => 'case_study_contact_sheet'] + ($month === null ? [] : ['month' => $month]);

    $this->actingAs(sheetUser())->getJson(route('exports.download', $query))
        ->assertStatus(422)->assertJsonValidationErrors('month');
})->with([
    'missing' => [null],
    'malformed' => ['2025-1'],
    'month 13' => ['2025-13'],
    'before 2000' => ['1999-12'],
    'future' => [fn () => now()->addMonths(2)->format('Y-m')],
]);

it('accepts the current business month', function () {
    sheetFor(sheetUser(), ['month' => now(config('app.business_timezone'))->format('Y-m')]);
});

it('audits the download with filter keys and the rows, and no personal data', function () {
    $person = Person::factory()->create(['full_name' => 'اسم لا يظهر في السجل']);
    CaseStudy::factory()->create(['person_id' => $person->id, 'letter_date' => '2025-01-10', 'sender_name' => 'جهة لا تظهر']);
    $user = sheetUser();

    sheetFor($user, ['month' => '2025-01', 'status' => 'pending']);

    $entry = Activity::query()->where('log_name', 'export')->latest('id')->firstOrFail();
    $json = json_encode($entry->properties, JSON_UNESCAPED_UNICODE);

    expect($entry->properties['table'])->toBe('case_study_contact_sheet')
        ->and($entry->properties['rows'])->toBe(1)
        ->and($entry->properties['filter_keys'])->toBe(['month', 'status'])
        ->and($json)->not->toContain($person->full_name)
        ->and($json)->not->toContain((string) $person->national_id)
        ->and($json)->not->toContain((string) $person->phone_primary)
        ->and($json)->not->toContain('جهة لا تظهر')
        ->and($entry->properties['columns'])->toBe(['name', 'national_id', 'phone', 'governorate', 'sector', 'region', 'task', 'amount', 'currency', 'day', 'date', 'sender']);
});

it('refuses a second download of the same user while one runs', function () {
    $user = sheetUser();
    $lease = app(ExportConcurrencyGuard::class)->lease($user->id);

    $this->actingAs($user)->get(route('exports.download', ['type' => 'case_study_contact_sheet', 'month' => '2025-01']))->assertStatus(429);

    $lease->release();
});

it('reads a chunk with a constant number of queries, whatever the studies', function () {
    $count = function (int $studies): int {
        CaseStudy::query()->delete();
        CaseStudy::factory()->count($studies)->create(['letter_date' => '2025-01-10']);
        $user = sheetUser();
        RateLimiter::clear('export');
        DB::flushQueryLog();
        DB::enableQueryLog();
        sheetFor($user, ['month' => '2025-01']);
        $selects = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'from `case_studies`') || str_contains($q['query'], 'from `persons`'))->count();
        DB::disableQueryLog();

        return $selects;
    };

    expect($count(2))->toBe($count(30))->and($count(2))->toBe(2);
});
