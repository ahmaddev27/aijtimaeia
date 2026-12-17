<?php

use App\Models\Correspondence;
use App\Models\Governorate;
use App\Services\Correspondences\CorrespondenceDocumentService;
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
