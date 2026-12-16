<?php

use App\Models\CaseStudy;
use App\Models\DocumentSequence;
use App\Models\Setting;
use App\Models\User;
use App\Repositories\Contracts\SettingsRepository;
use App\Repositories\Eloquent\EloquentSettingsRepository;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Services\OutgoingNumberService;
use App\Services\Pdf\CaseStudyLetterRenderer;
use App\Services\SettingsService;
use App\Support\BusinessTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function settingsManager(): User
{
    Permission::findOrCreate('settings.manage', 'web');

    return User::factory()->create()->givePermissionTo('settings.manage');
}

/** A valid 1x1 PNG. */
function tinyPng(): string
{
    return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
}

/** @return array<string, mixed> */
function letterPayload(array $override = []): array
{
    return array_merge([
        'signatory_name' => 'موقّع تجريبي',
        'recipient_name' => 'مرسل إليه تجريبي',
        'recipient_title' => 'مسمى تجريبي',
        'second_signatory_name' => '',
        'second_signatory_title' => '',
        'header_mode' => 'blank',
        'paper_size' => 'A5',
        'max_pdf_rows' => 500,
    ], $override);
}

/** Reserves a number the way a save does, then soft-deletes nothing: the study keeps the number. */
function reserveStudyNumber(): CaseStudy
{
    return DB::transaction(function (): CaseStudy {
        $number = app(OutgoingNumberService::class)->next(now());

        return CaseStudy::factory()->create(['outgoing_number' => $number->number, 'outgoing_year' => $number->year]);
    });
}

it('answers 403 on every letter-settings route without settings.manage', function (string $method, string $name) {
    $this->actingAs(User::factory()->create());

    $this->call($method, route($name))->assertForbidden();
})->with([
    ['get', 'admin.letter-settings.edit'],
    ['put', 'admin.letter-settings.update'],
    ['post', 'admin.letter-settings.header-image.store'],
    ['delete', 'admin.letter-settings.header-image.destroy'],
    ['post', 'admin.letter-settings.next-number'],
]);

it('shows the screen with defaults on a fresh install', function () {
    $this->actingAs(settingsManager())->get(route('admin.letter-settings.edit'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/letter-settings/index')
            ->where('settings.paper_size', 'A4')
            ->where('settings.header_mode', 'blank')
            ->where('settings.max_pdf_rows', 1000)
            ->where('has_header_image', false)
            ->where('next_number.next', 1));
});

it('keeps the page props the tabs read unchanged', function () {
    $this->actingAs(settingsManager())->get(route('admin.letter-settings.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('settings', fn (Assert $settings) => $settings
                ->hasAll(['signatory_name', 'header_mode', 'paper_size', 'max_pdf_rows'])
                ->etc())
            ->has('next_number.year')
            ->has('has_header_image'));
});

it('saves the settings, reads them from the cache and audits each change', function () {
    $user = settingsManager();

    $this->actingAs($user)->put(route('admin.letter-settings.update'), letterPayload())->assertRedirect();

    $service = app(SettingsService::class);
    expect($service->letter()->paperSize)->toBe('A5')
        ->and($service->letter()->signatoryName)->toBe('موقّع تجريبي')
        ->and($service->get(SettingsService::MAX_PDF_ROWS))->toBe(500)
        ->and(Cache::has(app(SettingsService::class)->versionedKey(SettingsService::CACHE_ALL)))->toBeTrue();

    DB::enableQueryLog();
    $service->all();
    expect(DB::getQueryLog())->toBe([]);

    $entry = Activity::query()->where('log_name', 'settings')->get()
        ->first(fn (Activity $a) => isset($a->attribute_changes['attributes'][SettingsService::PAPER_SIZE]));
    expect($entry->attribute_changes['old'][SettingsService::PAPER_SIZE])->toBe('A4')
        ->and($entry->causer_id)->toBe($user->id);
});

it('reads the old value under the lock of the write, so the audit never logs a stale one', function () {
    $repository = Mockery::mock(EloquentSettingsRepository::class)->makePartial();
    $repository->shouldReceive('valuesOf')->never();
    $repository->shouldReceive('lockedValuesOf')->once()->andReturnUsing(function (array $keys): array {
        expect(DB::transactionLevel())->toBeGreaterThan(0);

        return [SettingsService::PAPER_SIZE => json_encode('A5')];
    });
    app()->instance(SettingsRepository::class, $repository);
    app()->forgetInstance(SettingsService::class);

    app(SettingsService::class)->update([SettingsService::PAPER_SIZE => 'A4'], null);

    $entry = Activity::query()->where('log_name', 'settings')->firstOrFail();
    expect($entry->attribute_changes['old'][SettingsService::PAPER_SIZE])->toBe('A5');
});

it('takes the defaults from config/letter.php', function () {
    config(['letter.signatory_name' => 'موقّع افتراضي', 'letter.paper' => 'a5', 'letter.max_pdf_rows' => 700]);

    $defaults = SettingsService::defaults();

    expect($defaults[SettingsService::SIGNATORY_NAME])->toBe('موقّع افتراضي')
        ->and($defaults[SettingsService::PAPER_SIZE])->toBe('A5')
        ->and($defaults[SettingsService::MAX_PDF_ROWS])->toBe(700);
});

it('does not audit a value that did not change', function () {
    $this->actingAs(settingsManager());
    $this->put(route('admin.letter-settings.update'), letterPayload());
    $before = Activity::query()->where('log_name', 'settings')->count();

    $this->put(route('admin.letter-settings.update'), letterPayload());

    expect(Activity::query()->where('log_name', 'settings')->count())->toBe($before);
});

it('refuses invalid values with 422', function (array $override, string $field) {
    $this->actingAs(settingsManager())
        ->put(route('admin.letter-settings.update'), letterPayload($override))
        ->assertSessionHasErrors($field);
})->with([
    'rows below range' => [['max_pdf_rows' => 99], 'max_pdf_rows'],
    'rows above range' => [['max_pdf_rows' => 5001], 'max_pdf_rows'],
    'paper size' => [['paper_size' => 'A3'], 'paper_size'],
    'header mode' => [['header_mode' => 'logo'], 'header_mode'],
    'image mode without an image' => [['header_mode' => 'image'], 'header_mode'],
    'empty signatory' => [['signatory_name' => ''], 'signatory_name'],
    'empty recipient' => [['recipient_name' => ''], 'recipient_name'],
    'long second signatory' => [['second_signatory_name' => str_repeat('م', 151)], 'second_signatory_name'],
]);

it('saves the correspondence recipient and the optional second signatory', function () {
    $this->actingAs(settingsManager())
        ->put(route('admin.letter-settings.update'), letterPayload(['second_signatory_name' => 'موقّع ثان', 'second_signatory_title' => 'مسمى ثان']))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $letter = app(SettingsService::class)->letter();
    expect($letter->recipientName)->toBe('مرسل إليه تجريبي')
        ->and($letter->recipientTitle)->toBe('مسمى تجريبي')
        ->and($letter->secondSignatoryName)->toBe('موقّع ثان')
        ->and($letter->secondSignatoryTitle)->toBe('مسمى ثان');
});

it('accepts the limits of export.max_pdf_rows', function (int $rows) {
    $this->actingAs(settingsManager())
        ->put(route('admin.letter-settings.update'), letterPayload(['max_pdf_rows' => $rows]))
        ->assertSessionHasNoErrors();
})->with([100, 5000]);

it('stores the header image in the database, not on disk, and keeps it out of the audit trail', function () {
    $storage = fn () => collect(File::allFiles(storage_path('app')))->map->getPathname()->sort()->values()->all();
    $before = $storage();
    $file = UploadedFile::fake()->createWithContent('head.png', tinyPng());

    $this->actingAs(settingsManager())
        ->post(route('admin.letter-settings.header-image.store'), ['image' => $file])
        ->assertSessionHasNoErrors();

    expect($storage())->toBe($before)
        ->and(Setting::query()->where('key', SettingsService::HEADER_IMAGE)->value('value'))->toStartWith('data:image/png;base64,')
        ->and(app(SettingsService::class)->headerImage())->toStartWith('data:image/png;base64,')
        ->and(array_key_exists(SettingsService::HEADER_IMAGE, app(SettingsService::class)->all()))->toBeFalse();

    $logged = Activity::query()->where('log_name', 'settings')->get()->map(fn (Activity $a) => json_encode([$a->attribute_changes, $a->properties]))->implode('');
    expect($logged)->toContain(SettingsService::HEADER_IMAGE)->not->toContain('base64');
});

it('refuses a header image that is too big, not an image, or an SVG', function (string $name, string $content) {
    $this->actingAs(settingsManager())
        ->post(route('admin.letter-settings.header-image.store'), ['image' => UploadedFile::fake()->createWithContent($name, $content)])
        ->assertSessionHasErrors('image');

    expect(Setting::query()->where('key', SettingsService::HEADER_IMAGE)->exists())->toBeFalse();
})->with([
    'over 1 MB' => ['big.png', str_repeat("\0", 1_048_577)],
    'text file' => ['note.png', 'not an image'],
    'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>'],
    'svg named png' => ['logo.png', '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"></svg>'],
]);

it('refuses a missing image', function () {
    $this->actingAs(settingsManager())
        ->post(route('admin.letter-settings.header-image.store'))
        ->assertSessionHasErrors('image');
});

it('prints an uploaded image at once, keeps it when blank paper is chosen, and goes back to blank when it is removed', function () {
    $mode = fn (): string => app(SettingsService::class)->letter()->headerMode;
    $upload = fn () => $this->post(route('admin.letter-settings.header-image.store'), ['image' => UploadedFile::fake()->createWithContent('h.png', tinyPng())]);
    $this->actingAs(settingsManager());

    $upload()->assertSessionHasNoErrors();
    expect($mode())->toBe('image');

    $this->put(route('admin.letter-settings.update'), letterPayload(['header_mode' => 'blank']))->assertSessionHasNoErrors();
    expect($mode())->toBe('blank')
        ->and(app(SettingsService::class)->headerImage())->not->toBeNull();

    $upload()->assertSessionHasNoErrors();
    expect($mode())->toBe('image');

    $this->delete(route('admin.letter-settings.header-image.destroy'))->assertRedirect();

    expect(app(SettingsService::class)->headerImage())->toBeNull()
        ->and(app(SettingsService::class)->letter()->headerMode)->toBe('blank');
});

it('does not touch the cache when the write is rolled back', function () {
    $service = app(SettingsService::class);
    $service->all();

    try {
        DB::transaction(function () use ($service): void {
            $service->update([SettingsService::PAPER_SIZE => 'A5'], null);
            expect(Cache::has(app(SettingsService::class)->versionedKey(SettingsService::CACHE_ALL)))->toBeTrue();
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect($service->letter()->paperSize)->toBe('A4');
});

it('prints the new signatory on old letters too, for every status', function () {
    $service = app(CaseStudyLetterService::class);
    $renderer = app(CaseStudyLetterRenderer::class);
    $person = ['full_name' => 'فلان الفلاني', 'national_id' => FakeNationalId::withChecksum(), 'gender' => 'male', 'marital_status' => 'single'];
    $studies = [
        CaseStudy::factory()->create(['person_snapshot' => $person]),
        CaseStudy::factory()->disbursed()->create(['person_snapshot' => $person]),
        CaseStudy::factory()->rejected()->create(['person_snapshot' => $person]),
    ];

    $this->actingAs(settingsManager())->put(route('admin.letter-settings.update'), letterPayload())->assertRedirect();

    foreach ($studies as $study) {
        $html = $renderer->html($service->data($study));
        expect($html)->toContain('موقّع تجريبي');
    }
});

describe('next outgoing number', function () {
    it('makes the next study take exactly N and creates the year row when missing', function () {
        expect(DocumentSequence::query()->count())->toBe(0);

        $this->actingAs(settingsManager())->post(route('admin.letter-settings.next-number'), ['next_number' => 50])->assertSessionHasNoErrors();

        expect(DocumentSequence::query()->where('year', BusinessTime::year())->value('last_number'))->toBe(49)
            ->and(reserveStudyNumber()->outgoing_number)->toBe(50)
            ->and(reserveStudyNumber()->outgoing_number)->toBe(51);
    });

    it('accepts Hindi digits', function () {
        $this->actingAs(settingsManager())->post(route('admin.letter-settings.next-number'), ['next_number' => '٧٠'])->assertSessionHasNoErrors();

        expect(DocumentSequence::query()->value('last_number'))->toBe(69);
    });

    it('refuses a number that is not above last_number, so the sequence never decreases', function (int $value) {
        reserveStudyNumber();
        reserveStudyNumber();
        reserveStudyNumber();

        $this->actingAs(settingsManager())->post(route('admin.letter-settings.next-number'), ['next_number' => $value])
            ->assertSessionHasErrors('next_number');

        expect(DocumentSequence::query()->value('last_number'))->toBe(3);
    })->with([1, 2, 3]);

    it('counts the number of a soft-deleted study as used', function () {
        $study = reserveStudyNumber();
        DocumentSequence::query()->update(['last_number' => 0]);
        $study->delete();

        $this->actingAs(settingsManager());
        $this->post(route('admin.letter-settings.next-number'), ['next_number' => $study->outgoing_number])
            ->assertSessionHasErrors('next_number');

        $this->post(route('admin.letter-settings.next-number'), ['next_number' => $study->outgoing_number + 1])
            ->assertSessionHasNoErrors();
    });

    it('never hands out a deleted number again', function () {
        $first = reserveStudyNumber();
        $first->delete();

        expect(reserveStudyNumber()->outgoing_number)->toBe($first->outgoing_number + 1);
    });

    it('ignores the numbers of other years', function () {
        CaseStudy::factory()->create(['outgoing_number' => 900, 'outgoing_year' => BusinessTime::year() - 1]);

        $this->actingAs(settingsManager())->post(route('admin.letter-settings.next-number'), ['next_number' => 5])
            ->assertSessionHasNoErrors();
    });

    it('audits the old and the new value', function () {
        $user = settingsManager();
        $this->actingAs($user)->post(route('admin.letter-settings.next-number'), ['next_number' => 20]);

        $entry = Activity::query()->where('log_name', 'settings')->latest('id')->first();

        expect($entry->attribute_changes['old']['next_outgoing_number'])->toBe(1)
            ->and($entry->attribute_changes['attributes']['next_outgoing_number'])->toBe(20)
            ->and($entry->causer_id)->toBe($user->id);
    });

    it('rejects garbage and zero', function (mixed $value) {
        $this->actingAs(settingsManager())->post(route('admin.letter-settings.next-number'), ['next_number' => $value])
            ->assertSessionHasErrors('next_number');
    })->with(['', 'abc', 0, -4, 1.5]);
});

it('reads the new value after an update even when an old-version entry holds the previous one', function () {
    $service = app(SettingsService::class);
    $service->update([SettingsService::PAPER_SIZE => 'A4'], null);
    $oldKey = $service->versionedKey(SettingsService::CACHE_ALL);
    $service->all();

    $service->update([SettingsService::PAPER_SIZE => 'A5'], null);
    // A reader that read the database before the commit fills the old version's key late.
    Cache::put($oldKey, [SettingsService::PAPER_SIZE => 'A4']);

    expect($service->versionedKey(SettingsService::CACHE_ALL))->not->toBe($oldKey)
        ->and($service->letter()->paperSize)->toBe('A5');
});

it('refuses a header image whose pixel count is too high even when the file is small', function () {
    $image = imagecreatetruecolor(5000, 5000);
    ob_start();
    imagepng($image, null, 9);
    $png = (string) ob_get_clean();

    expect(strlen($png))->toBeLessThan(1_048_576);

    $this->actingAs(settingsManager())
        ->post(route('admin.letter-settings.header-image.store'), ['image' => UploadedFile::fake()->createWithContent('wide.png', $png)])
        ->assertSessionHasErrors(['image' => __('letter_settings.image.too_many_pixels')]);

    expect(Setting::query()->where('key', SettingsService::HEADER_IMAGE)->exists())->toBeFalse();
});
