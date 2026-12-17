<?php

use App\Models\Governorate;
use App\Models\Person;
use App\Models\Region;
use App\Models\User;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Lookups\LookupMapCache;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\DataCopyFixtures;

uses(RefreshDatabase::class);

beforeEach(function () {
    app(LookupMapCache::class)->forgetAll();
    $this->user = DataCopyFixtures::copier();
    $this->confirmed = ['auth.password_confirmed_at' => time()];
});

it('streams one workbook of seven sheets in order, with the right row counts', function () {
    $seeded = DataCopyFixtures::seedRegistry();

    $response = $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.excel'));
    $sheets = DataCopyFixtures::readWorkbook($response->streamedContent());

    $response->assertOk();
    expect(array_keys($sheets))->toBe(['الهيكل', 'الأدوار التنظيمية', 'المحافظات', 'القواطع', 'المناطق', 'المهام', 'اللجان'])
        ->and(array_map(fn (array $rows): int => count($rows) - 1, array_values($sheets)))
        ->toBe(array_values([$seeded['persons'], $seeded['person_roles'], $seeded['governorates'], $seeded['sectors'], $seeded['regions'], $seeded['org_tasks'], $seeded['committees']]));
});

it('writes names instead of ids, the national id as text and the deleted people nowhere', function () {
    DataCopyFixtures::seedRegistry();
    $deleted = Person::onlyTrashed()->sole();

    $content = $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.excel'))->streamedContent();
    $sheets = DataCopyFixtures::readWorkbook($content);
    $people = $sheets['الهيكل'];
    $first = Person::query()->orderBy('id')->first();

    expect($people[0][0])->toBe('الهوية')
        ->and($people[1][0])->toBe($first->national_id)
        ->and($people[1][9])->toBe(Governorate::query()->value('name'))
        ->and($people[1][11])->toBe(Region::query()->value('name'))
        ->and(json_encode($sheets, JSON_UNESCAPED_UNICODE))->not->toContain($deleted->national_id)
        ->and($sheets['اللجان'][1][1])->toBe('غير مفعّل')
        ->and($sheets['المناطق'][0])->toBe(['الاسم', 'القاطع', 'المحافظة', 'حالة التفعيل']);
});

it('sends the file uncached with the date in its name', function () {
    $response = $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.excel'));
    $response->streamedContent();

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Disposition'))->toContain('data-copy-'.BusinessTime::now()->format('Ymd'))->toContain('.xlsx')
        ->and($response->headers->get('Content-Type'))->toContain('spreadsheetml');
});

it('writes one audit entry with the format and the counts and no values', function () {
    DataCopyFixtures::seedRegistry();

    $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.excel'))->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['type'])->toBe('data_copy')
        ->and($entry->properties['table'])->toBe('data_copy')
        ->and($entry->properties['format'])->toBe('xlsx')
        ->and($entry->properties['persons'])->toBe(3)
        ->and($entry->properties['person_roles'])->toBe(2)
        ->and($entry->causer_id)->toBe($this->user->id)
        ->and(json_encode($entry->properties))->not->toContain(Person::query()->value('national_id'));
});

it('answers 403 without the permission, before the password confirmation', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.data-copy.excel'))->assertForbidden();
});

it('sends a user who has not confirmed the password to the confirmation page', function () {
    $this->actingAs($this->user)->get(route('admin.data-copy.excel'))->assertRedirect(route('password.confirm'));

    expect(Activity::query()->where('log_name', 'export')->count())->toBe(0);
});

it('sends a guest to the login page', function () {
    $this->get(route('admin.data-copy.excel'))->assertRedirect(route('login'));
});

it('refuses with 429 while the user has an export running, and frees the lock afterwards', function () {
    $lease = app(ExportConcurrencyGuard::class)->lease($this->user->id);

    $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.excel'))->assertStatus(429);
    $lease->release();

    $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.excel'))->streamedContent();
    expect(Activity::query()->where('log_name', 'export')->where('properties->refused', 'user_busy')->count())->toBe(1);
});

it('allows a small number of downloads an hour per user', function () {
    config(['export.data_copy.per_hour' => 2]);
    $get = fn () => $this->actingAs($this->user)->withSession($this->confirmed)->get(route('admin.data-copy.excel'));

    $get()->streamedContent();
    $get()->streamedContent();

    $get()->assertStatus(429);
});
