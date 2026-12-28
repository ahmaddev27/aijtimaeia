<?php

use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\PersonRole;
use App\Services\Correspondences\CorrespondenceDocumentService;
use App\Services\Lookups\LookupMapCache;
use App\Services\Pdf\CorrespondenceRenderer;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Corr::recipient();
});
afterEach(fn () => FakeViteManifest::remove());

function groupLetter(): Correspondence
{
    $governorate = Governorate::factory()->create();
    $ids = [Corr::study($governorate, '100.00')->id, Corr::study($governorate, '50.00')->id];
    test()->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => $ids]);
    test()->flushSession();

    return Correspondence::query()->sole();
}

it('streams the pdf with no-store and writes an export audit entry', function () {
    $letter = groupLetter();

    $response = $this->actingAs(Corr::user())->get(route('correspondences.pdf', $letter->id))->assertOk();

    expect(substr($response->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Activity::query()->where('log_name', 'export')->count())->toBe(1);
});

it('streams the letter as a Word file with no-store and writes its own export entry', function () {
    $letter = groupLetter();

    $response = $this->actingAs(Corr::user())->get(route('correspondences.word', $letter->id))->assertOk()
        ->assertDownload("correspondence-{$letter->outgoing_number}-{$letter->outgoing_year}.docx");

    expect(substr($response->streamedContent(), 0, 2))->toBe('PK')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(Activity::query()->where('log_name', 'export')->sole()->properties['format'])->toBe('docx');
});

it('answers 404 for a letter that does not exist', function () {
    $this->actingAs(Corr::user())->get(route('correspondences.pdf', 999999))->assertNotFound();
});

it('reprints the same data after an amount, a recipient or a signatory changes', function () {
    $letter = groupLetter();
    $documents = app(CorrespondenceDocumentService::class);
    $before = $documents->data($letter);

    DB::table('case_studies')->update(['amount' => '999.00']);
    app(SettingsService::class)->update([
        SettingsService::RECIPIENT_NAME => 'مستلم جديد',
        SettingsService::SIGNATORY_NAME => 'موقع جديد',
    ], null);

    expect($documents->data(Correspondence::query()->findOrFail($letter->id)))->toEqual($before);
});

it('reprints the same lines after the study and its person are edited', function () {
    $letter = groupLetter();
    $documents = app(CorrespondenceDocumentService::class);
    $before = $documents->data($letter);

    DB::table('case_studies')->update(['person_snapshot' => json_encode(['full_name' => 'اسم بعد التعديل', 'national_id' => 'x', 'gender' => 'female'])]);
    DB::table('persons')->update(['full_name' => 'اسم آخر للشخص']);
    DB::table('governorates')->update(['name' => DB::raw("CONCAT(name, ' جديد')")]);

    $after = $documents->data(Correspondence::query()->findOrFail($letter->id));

    expect($after)->toEqual($before)
        ->and($after->lines[0]->name)->toBe('اسم تجريبي للدراسة');
});

it('prints one signature even on a letter that was stored with a second one', function () {
    $letter = groupLetter();
    DB::table('correspondences')->update(['second_signatory_name' => 'موقع ثان', 'second_signatory_title' => 'صفة']);

    $html = app(CorrespondenceRenderer::class)->html(app(CorrespondenceDocumentService::class)->data($letter->fresh()));

    expect($html)->not->toContain('موقع ثان')
        ->and(substr_count($html, 'class="signature"'))->toBe(1);
});

it('lists the letters and shares the page props', function () {
    groupLetter();

    $this->actingAs(Corr::user())->get(route('correspondences.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('correspondences/index')->has('correspondences.data', 1)->where('can.create', true));
});

/** A group letter of two studies from two governorates, as the create route makes it. */
function mixedGroupLetter(): Correspondence
{
    $ids = [
        Corr::study(Governorate::factory()->create(['name' => 'محافظة السهل']))->id,
        Corr::study(Governorate::factory()->create(['name' => 'محافظة الجبل']))->id,
    ];
    test()->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => $ids]);
    test()->flushSession();

    return Correspondence::query()->sole();
}

function letterHtml(Correspondence $letter): string
{
    return app(CorrespondenceRenderer::class)->html(app(CorrespondenceDocumentService::class)->data($letter->fresh()));
}

it('prints a mixed letter with its governorates in the sentence and a governorate column', function () {
    $html = letterHtml(mixedGroupLetter());

    expect($html)->toContain('<th>المحافظة</th>')
        ->and($html)->toContain('<td>محافظة السهل</td>')
        ->and($html)->toContain('<td>محافظة الجبل</td>')
        ->and($html)->toMatch('/أسماؤهم من محافظتي (السهل والجبل|الجبل والسهل) في الكشف/u')
        ->and($html)->toContain('colspan="6"');
});

it('prints a single-governorate letter with the governorate in the sentence and no governorate column', function () {
    $letter = groupLetter();
    $name = (string) preg_replace('/^محافظة\s+/u', '', (string) $letter->governorate_name);
    $html = letterHtml($letter);

    expect($html)->toContain(' من محافظة '.$name)
        ->and($html)->not->toContain('<th>المحافظة</th>')
        ->and($html)->toContain('colspan="5"');
});

it('shows «عدة محافظات» in the letters list for a mixed letter and the name for a single one', function () {
    mixedGroupLetter();
    $this->actingAs(Corr::user())->get(route('correspondences.index'))
        ->assertInertia(fn ($page) => $page->where('correspondences.data.0.governorate', __('correspondences.several_governorates')));

    Correspondence::query()->delete();
    groupLetter();
    $this->actingAs(Corr::user())->get(route('correspondences.index'))
        ->assertInertia(fn ($page) => $page->where('correspondences.data.0.governorate', Correspondence::query()->sole()->governorate_name));
});

it('reads the governorate of each line live from its study, so a rename changes the reprint', function () {
    $letter = mixedGroupLetter();

    expect(collect(app(CorrespondenceDocumentService::class)->data($letter)->lines)->pluck('governorate')->sort()->values()->all())
        ->toBe(['محافظة الجبل', 'محافظة السهل']);

    Governorate::query()->where('name', 'محافظة الجبل')->update(['name' => 'محافظة الوادي']);
    app(LookupMapCache::class)->forgetAll();

    expect(collect(app(CorrespondenceDocumentService::class)->data($letter)->lines)->pluck('governorate')->all())->toContain('محافظة الوادي');
});

it('offers the studies of every governorate for a currency, or of one governorate when narrowed', function () {
    $near = Governorate::factory()->create();
    $far = Governorate::factory()->create();
    Corr::study($near);
    Corr::study($far);

    $this->actingAs(Corr::user())->get(route('correspondences.create', ['currency' => 'ILS']))
        ->assertInertia(fn ($page) => $page->has('candidates.data', 2)->has('candidates.data.0.governorate'));
    $this->actingAs(Corr::user())->get(route('correspondences.create', ['currency' => 'ILS', 'governorate_id' => $near->id]))
        ->assertInertia(fn ($page) => $page->has('candidates.data', 1));
    $this->actingAs(Corr::user())->get(route('correspondences.create'))
        ->assertInertia(fn ($page) => $page->where('candidates', null));
});

/** A group letter of studies of the given governorates, `null` meaning a study with no governorate. */
function groupLetterOf(?Governorate ...$governorates): Correspondence
{
    $ids = array_map(function (?Governorate $governorate): int {
        $study = Corr::study($governorate ?? Governorate::factory()->create());
        $governorate === null && DB::table('case_studies')->where('id', $study->id)->update(['governorate_id' => null]);

        return $study->id;
    }, $governorates);
    test()->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => $ids]);
    test()->flushSession();

    return Correspondence::query()->latest('id')->firstOrFail();
}

it('does not call one governorate beside a study with none a mix', function () {
    $letter = groupLetterOf(Governorate::factory()->create(['name' => 'محافظة السهل']), null);
    $html = letterHtml($letter);

    expect($letter->governorate_name)->toBe('محافظة السهل')
        ->and($html)->toContain('أسماؤهم من محافظة السهل في الكشف')
        ->and($html)->not->toContain('<th>المحافظة</th>');
});

it('does not call studies with no governorate at all a mix', function () {
    $html = letterHtml(groupLetterOf(null, null));

    expect($html)->not->toContain('<th>المحافظة</th>')->and($html)->not->toContain(' من محافظة ');
});

it('prints a dash in the governorate cell of a study with none when the column shows', function () {
    $letter = groupLetterOf(Governorate::factory()->create(['name' => 'محافظة السهل']), Governorate::factory()->create(['name' => 'محافظة الجبل']));
    $study = DB::table('correspondence_case_studies')->where('correspondence_id', $letter->id)->orderByDesc('id')->value('case_study_id');
    DB::table('case_studies')->where('id', $study)->update(['governorate_id' => null]);
    $third = Corr::study(Governorate::factory()->create());
    DB::table('correspondence_case_studies')->insert([
        'correspondence_id' => $letter->id, 'case_study_id' => $third->id, 'amount' => '5.00', 'currency' => 'ILS', 'full_name' => 'ثالث', 'national_id' => 'x',
    ]);

    expect(letterHtml($letter))->toContain('<th>المحافظة</th>')->and(letterHtml($letter))->toContain('<td>—</td>');
});

/**
 * A group letter of two studies of one governorate, each with its own columns.
 *
 * @param  array<string, mixed>  $first
 * @param  array<string, mixed>  $second
 */
function sentGroupLetter(array $first, array $second): Correspondence
{
    $plain = Governorate::factory()->create(['name' => 'السهل']);
    Governorate::factory()->create(['name' => 'الجبل']);
    $ids = [Corr::study($plain, state: $first)->id, Corr::study($plain, state: $second)->id];
    app(LookupMapCache::class)->forgetAll();
    test()->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'group', 'study_ids' => $ids])->assertSessionHasNoErrors();
    test()->flushSession();

    return Correspondence::query()->latest('id')->firstOrFail();
}

it('names the sending parties of a group letter, each once', function (array $senders, string $expected) {
    [$first, $second] = array_map(fn (string $name): array => ['sender_type' => 'other', 'sender_name' => $name], $senders);

    expect(letterHtml(sentGroupLetter($first, $second)))->toContain("أسماؤهم من {$expected} في الكشف المرفق");
})->with([
    'one governorate twice' => [['الجبل', 'محافظة الجبل'], 'محافظة الجبل'],
    'two governorates' => [['السهل', 'الجبل'], 'محافظتي السهل والجبل'],
    'a governorate and a committee' => [['لجنة تجريبية', 'السهل'], 'محافظة السهل ولجنة تجريبية'],
    'a committee alone' => [['لجنة تجريبية', 'لجنة تجريبية'], 'لجنة تجريبية'],
]);

it('names the sender between brackets on an individual letter, or the governorate of the study', function (?string $sender, string $expected) {
    $study = Corr::study(Governorate::factory()->create(['name' => 'السهل']));
    DB::table('case_studies')->where('id', $study->id)->update(['sender_name' => $sender]);
    test()->actingAs(Corr::user())->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]])->assertSessionHasNoErrors();

    expect(letterHtml(Correspondence::query()->sole()))->toContain("( {$expected} )");
})->with([
    'a committee' => ['لجنة تجريبية', 'لجنة تجريبية'],
    'nobody' => [null, 'محافظة السهل'],
]);

it('fills the role of a line that was stored without one from the registry, and keeps one emptied by hand', function () {
    $letter = groupLetter();
    $lines = DB::table('correspondence_case_studies')->where('correspondence_id', $letter->id)->orderBy('id')->get();
    $people = DB::table('case_studies')->whereIn('id', $lines->pluck('case_study_id'))->pluck('person_id');
    DB::table('case_studies')->update(['task_title' => null]);
    $people->each(fn (int $person) => PersonRole::factory()->create(['person_id' => $person, 'title' => 'صفة السجل']));
    DB::table('correspondence_case_studies')->where('id', $lines[0]->id)->update(['task' => null]);
    DB::table('correspondence_case_studies')->where('id', $lines[1]->id)->update(['task' => '']);

    expect(array_column(app(CorrespondenceDocumentService::class)->data($letter)->lines, 'task'))->toBe(['صفة السجل', '']);
});
