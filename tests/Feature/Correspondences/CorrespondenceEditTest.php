<?php

use App\Enums\AuditLogName;
use App\Enums\ExternalCaseStatus;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\ExternalCase;
use App\Models\Governorate;
use App\Models\PersonRole;
use App\Models\User;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeNationalId;
use Tests\Support\FakePhone;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Corr::recipient();
    app(LookupMapCache::class)->forgetAll();
    $this->user = Corr::user(['correspondences.view', 'correspondences.create', 'case_studies.view', 'persons.update']);
});
afterEach(fn () => FakeViteManifest::remove());

/** An individual letter of a study with a description, or a group letter of several studies. */
function editableLetter(object $test, CaseStudy ...$studies): Correspondence
{
    $studies = $studies === [] ? [Corr::study(state: ['case_description' => 'يعاني من مرض'])] : $studies;
    $test->actingAs($test->user)->post(route('correspondences.store'), [
        'kind' => count($studies) > 1 ? 'group' : 'individual',
        'study_ids' => array_map(fn (CaseStudy $study): int => (int) $study->id, $studies),
    ])->assertSessionHasNoErrors();

    return Correspondence::query()->latest('id')->firstOrFail();
}

/** @param  array<string, mixed>  $body */
function saveLetter(object $test, Correspondence $letter, array $body = [], ?User $user = null): TestResponse
{
    $test->flushSession();

    return $test->actingAs($user ?? $test->user)->put(route('correspondences.update', $letter->id), $body);
}

/** @return list<object> the study lines of a letter */
function studyLines(Correspondence $letter): array
{
    return DB::table('correspondence_case_studies')->where('correspondence_id', $letter->id)->orderBy('id')->get()->all();
}

/** Makes a letter look like one made before roles, with no ID or phone either. */
function emptyLines(Correspondence $letter): void
{
    DB::table('correspondence_case_studies')->where('correspondence_id', $letter->id)->update(['task' => null, 'national_id' => '', 'phone' => null]);
}

function registryRole(CaseStudy $study, string $title): void
{
    PersonRole::factory()->create(['person_id' => $study->person_id, 'title' => $title]);
}

function editEntries(): int
{
    return Edit::updatedCount(AuditLogName::Correspondence->value);
}

function humanitarianLetter(object $test, Governorate $governorate): Correspondence
{
    $case = ExternalCase::factory()->create([
        'governorate_id' => $governorate->id, 'status' => ExternalCaseStatus::Disbursed, 'disbursed_at' => now(),
        'amount' => '100.00', 'currency' => 'USD', 'case_description' => 'يعاني من مرض',
        'person_snapshot' => ['full_name' => 'اسم تجريبي للحالة', 'national_id' => FakeNationalId::withChecksum(), 'gender' => 'female'],
    ]);
    $maker = Ext::user(['external_cases.view', 'correspondences.create'], $governorate);
    $test->actingAs($maker)->post(route('external-cases.correspondence.store', $case))->assertSessionHasNoErrors();

    return Correspondence::query()->latest('id')->firstOrFail();
}

it('shows an individual letter with the words around its text', function () {
    $study = Corr::study(state: ['case_description' => 'يعاني من مرض']);
    $study->person->update(['national_id' => null, 'national_id_raw' => null, 'phone_primary' => null]);
    registryRole($study, 'صفة السجل');
    $letter = editableLetter($this, $study);
    DB::table('correspondence_case_studies')->update(['task' => null]);
    $line = studyLines($letter)[0];

    $response = $this->actingAs($this->user)->get(route('correspondences.edit', $letter->id))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
    $response->assertInertia(fn (Assert $page) => $page->component('correspondences/edit')
        ->where('letter.id', $letter->id)
        ->where('letter.number', Edit::number($letter))
        ->where('letter.date', $letter->letter_date->format('d-m-Y'))
        ->where('letter.kind', 'individual')
        ->where('letter.kind_label', $letter->kind->label())
        ->has('letter.total_text')
        ->has('letter.amount_words')
        ->where('letter.reason', 'مرض')
        ->where('letter.has_roles', true)
        ->has('sentence.before')
        ->has('sentence.after')
        ->has('lines', 1)
        ->where('lines.0.id', $line->id)
        ->where('lines.0.name', $line->full_name)
        ->where('lines.0.national_id', $line->national_id)
        ->where('lines.0.phone', $line->phone)
        ->where('lines.0.governorate', null)
        ->has('lines.0.amount_text')
        ->where('lines.0.role', 'صفة السجل')
        ->where('source.url', route('case-studies.show', $study->id, false))
        ->where('source.label', __('correspondences.open_study'))
        ->where('person', null)
        ->where('back', route('correspondences.index', absolute: false))
        ->where('can.print', true));
});

it('fills a missing ID and phone from the registry, else links to the person for who may edit them', function () {
    $study = Corr::study();
    $phone = FakePhone::local();
    $study->person->update(['phone_primary' => $phone, 'national_id' => null, 'national_id_raw' => null]);
    $letter = editableLetter($this, $study);
    emptyLines($letter);

    $this->actingAs($this->user)->get(route('correspondences.edit', $letter->id))->assertInertia(fn (Assert $page) => $page
        ->where('lines.0.phone', $phone)->where('lines.0.national_id', '')
        ->where('person.url', route('persons.edit', $study->person_id, false)));

    $this->actingAs(Corr::user())->get(route('correspondences.edit', $letter->id))->assertInertia(fn (Assert $page) => $page
        ->where('person', null)->where('source', null));
});

it('shows a group letter with a role per line and no sentence or text', function () {
    $governorate = Governorate::factory()->create();
    $letter = editableLetter($this, Corr::study($governorate), Corr::study($governorate));

    $this->actingAs($this->user)->get(route('correspondences.edit', $letter->id))->assertInertia(fn (Assert $page) => $page
        ->where('letter.kind', 'group')->where('letter.reason', null)->where('letter.amount_words', null)->where('letter.has_roles', true)
        ->where('sentence', null)->where('source', null)->where('person', null)
        ->has('lines', 2)->where('lines.0.governorate', $governorate->name)->where('lines.0.role', ''));
});

it('saves the text and the role under the same number without moving the stamp', function () {
    $letter = editableLetter($this);
    $before = Edit::row($letter);
    $line = studyLines($letter)[0];
    $this->travel(1)->days();

    saveLetter($this, $letter, ['reason' => 'يعاني من ظروف صحية.', 'roles' => [$line->id => 'صفة مكتوبة']])
        ->assertRedirect(route('correspondences.edit', $letter->id))
        ->assertSessionHas('status', __('correspondences.updated', ['number' => Edit::number($letter)]));

    $after = Edit::row($letter);
    expect($after['reason'])->toBe('ظروف صحية')
        ->and($after['updated_at'])->toBe($before['updated_at'])
        ->and($after['outgoing_number'])->toBe($before['outgoing_number'])
        ->and(studyLines($letter)[0]->task)->toBe('صفة مكتوبة');
    $pdf = $this->actingAs($this->user)->get(route('correspondences.pdf', $letter->id))->assertOk();
    expect(substr($pdf->streamedContent(), 0, 5))->toBe('%PDF-');
});

it('writes nothing and still answers success when nothing changed', function () {
    $letter = editableLetter($this);
    $row = Edit::row($letter);
    $lines = array_map(fn (object $line): array => (array) $line, studyLines($letter));
    DB::enableQueryLog();

    saveLetter($this, $letter)->assertRedirect(route('correspondences.edit', $letter->id))
        ->assertSessionHas('status', __('correspondences.updated', ['number' => Edit::number($letter)]));

    expect(collect(DB::getQueryLog())->filter(fn (array $q): bool => preg_match('/^update `correspondence/i', $q['query']) === 1))->toBeEmpty()
        ->and(Edit::row($letter))->toBe($row)
        ->and(array_map(fn (object $line): array => (array) $line, studyLines($letter)))->toBe($lines)
        ->and(editEntries())->toBe(0);
});

it('completes an old letter with no role, ID or phone by the save itself', function () {
    $study = Corr::study();
    $phone = FakePhone::local();
    $study->person->update(['phone_primary' => $phone]);
    registryRole($study, 'صفة السجل');
    $letter = editableLetter($this, $study);
    emptyLines($letter);

    saveLetter($this, $letter)->assertSessionHasNoErrors();

    $line = studyLines($letter)[0];
    expect($line->task)->toBe('صفة السجل')
        ->and($line->phone)->toBe($phone)
        ->and($line->national_id)->toBe((string) $study->person->fresh()->national_id);
    $entry = Edit::updatedEntry(AuditLogName::Correspondence->value);
    expect($entry->properties['person_fields'])->toContain('phone_primary')
        ->and((string) json_encode([$entry->properties, $entry->attribute_changes]))->not->toContain($phone);
});

it('leaves a role typed in another browser when the other save does not touch it', function () {
    $study = Corr::study();
    registryRole($study, 'صفة السجل');
    $letter = editableLetter($this, $study);
    emptyLines($letter);
    $line = studyLines($letter)[0];

    saveLetter($this, $letter, ['roles' => [$line->id => 'صفة مكتوبة']])->assertSessionHasNoErrors();
    saveLetter($this, $letter, ['reason' => 'نص آخر'])->assertSessionHasNoErrors();

    expect(studyLines($letter)[0]->task)->toBe('صفة مكتوبة');
});

it('keeps an emptied role empty and stores an emptied text as empty', function () {
    $study = Corr::study(state: ['case_description' => 'يعاني من مرض']);
    registryRole($study, 'صفة السجل');
    $letter = editableLetter($this, $study);
    $line = studyLines($letter)[0];

    saveLetter($this, $letter, ['reason' => null, 'roles' => [$line->id => null]])->assertSessionHasNoErrors();
    saveLetter($this, $letter)->assertSessionHasNoErrors();

    expect($letter->fresh()->reason)->toBe('')->and(studyLines($letter)[0]->task)->toBe('');
    $this->actingAs($this->user)->get(route('correspondences.edit', $letter->id))
        ->assertInertia(fn (Assert $page) => $page->where('letter.reason', '')->where('lines.0.role', ''));
});

it('saves a letter whose study was soft-deleted, with no link to it', function () {
    $study = Corr::study();
    $letter = editableLetter($this, $study);
    $study->delete();
    $line = studyLines($letter)[0];

    saveLetter($this, $letter, ['roles' => [$line->id => 'صفة مكتوبة']])->assertSessionHasNoErrors();

    expect(studyLines($letter)[0]->task)->toBe('صفة مكتوبة');
    $this->get(route('correspondences.edit', $letter->id))->assertInertia(fn (Assert $page) => $page->where('source', null));
});

it('does not make the old letter of a reverted and paid again study current by editing its text', function () {
    $study = Corr::study();
    $letter = editableLetter($this, $study);
    $this->travel(1)->days();
    $study->update(['disbursed_at' => now()]);
    $this->travel(1)->days();

    saveLetter($this, $letter, ['reason' => 'نص مصحح'])->assertSessionHasNoErrors();

    $new = editableLetter($this, $study->fresh());
    expect($new->id)->not->toBe($letter->id)->and(Correspondence::query()->count())->toBe(2);
});

it('refuses what does not belong to the letter and writes nothing', function (Closure $body, string $key) {
    $governorate = Governorate::factory()->create();
    $other = editableLetter($this);
    $letter = editableLetter($this, Corr::study($governorate), Corr::study($governorate));
    $row = Edit::row($letter);
    $lines = studyLines($letter);

    saveLetter($this, $letter, $body(studyLines($other)[0]->id, $lines[0]->id))->assertSessionHasErrors($key);

    expect(Edit::row($letter))->toBe($row)
        ->and(studyLines($letter))->toEqual($lines)
        ->and(editEntries())->toBe(0);
})->with([
    'a line of another letter' => [fn (int $foreign, int $own): array => ['roles' => [$own => 'صفة', $foreign => 'صفة']], 'roles'],
    'a text on a group letter' => [fn (int $foreign, int $own): array => ['reason' => 'نص', 'roles' => [$own => 'صفة']], 'reason'],
    'even an empty text on a group letter' => [fn (): array => ['reason' => null], 'reason'],
    'a role too long' => [fn (int $foreign, int $own): array => ['roles' => [$own => str_repeat('ص', 256)]], 'roles.*'],
]);

it('limits the length of the text', function () {
    $letter = editableLetter($this);

    saveLetter($this, $letter, ['reason' => str_repeat('ن', 5101)])->assertSessionHasErrors('reason');
    saveLetter($this, $letter, ['reason' => str_repeat('ن', 5100)])->assertSessionHasNoErrors();
});

it('answers 403 without the right to create letters', function () {
    $letter = editableLetter($this);
    $viewer = Corr::user(['correspondences.view']);

    $this->actingAs($viewer)->get(route('correspondences.edit', $letter->id))->assertForbidden();
    saveLetter($this, $letter, ['reason' => 'نص'], $viewer)->assertForbidden();
    expect($letter->fresh()->reason)->toBe('مرض');
});

it('answers 404 for a letter that does not exist', function () {
    $this->actingAs($this->user)->get(route('correspondences.edit', 999999))->assertNotFound();
    $this->actingAs($this->user)->put(route('correspondences.update', 999999))->assertNotFound();
});

it('lets a creator who may not view letters save, without a print', function () {
    $letter = editableLetter($this);
    $creator = Corr::user(['correspondences.create']);

    $this->actingAs($creator)->get(route('correspondences.edit', $letter->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.print', false)->where('back', route('dashboard', absolute: false)));
    saveLetter($this, $letter, ['reason' => 'نص'], $creator)->assertSessionHasNoErrors();
});

it('edits the text of a humanitarian letter only with the right to view its case', function () {
    $governorate = Governorate::factory()->create();
    $letter = humanitarianLetter($this, $governorate);
    $holder = Ext::user(['external_cases.view', 'correspondences.create'], $governorate);
    $line = DB::table('correspondence_external_cases')->where('correspondence_id', $letter->id)->sole();

    $this->actingAs($holder)->get(route('correspondences.edit', $letter->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('letter.has_roles', false)->where('person', null)
            ->where('source.label', __('correspondences.open_case'))
            ->where('lines.0.role', '')->where('lines.0.phone', ''));
    saveLetter($this, $letter, ['roles' => [$line->id => 'صفة']], $holder)->assertSessionHasErrors('roles');
    saveLetter($this, $letter, ['reason' => 'نص مكتوب'], $holder)->assertSessionHasNoErrors();
    expect($letter->fresh()->reason)->toBe('نص مكتوب');

    foreach ([Corr::user(), Ext::user(['external_cases.view', 'correspondences.create'], Governorate::factory()->create())] as $outsider) {
        $this->actingAs($outsider)->get(route('correspondences.edit', $letter->id))->assertForbidden();
        saveLetter($this, $letter, ['reason' => 'نص غريب'], $outsider)->assertForbidden();
    }
    expect($letter->fresh()->reason)->toBe('نص مكتوب');
});

it('offers the edit link in the list per row', function () {
    $governorate = Governorate::factory()->create();
    humanitarianLetter($this, $governorate);
    editableLetter($this);
    $flags = fn (User $user): array => array_column(
        $this->actingAs($user)->get(route('correspondences.index'))->viewData('page')['props']['correspondences']['data'],
        'can_edit',
    );

    $permissions = ['correspondences.view', 'correspondences.create', 'external_cases.view'];
    expect($flags(Corr::user()))->toBe([true, false])
        ->and($flags(Ext::user($permissions, $governorate)))->toBe([true, true])
        ->and($flags(Ext::user($permissions, Governorate::factory()->create())))->toBe([true, false])
        ->and($flags(Corr::user(['correspondences.view'])))->toBe([false, false]);
});

it('logs the old and new text and role of an individual letter, and no personal data', function () {
    $study = Corr::study(state: ['case_description' => 'يعاني من مرض']);
    $letter = editableLetter($this, $study);
    $line = studyLines($letter)[0];

    saveLetter($this, $letter, ['reason' => 'فقر', 'roles' => [$line->id => 'صفة مكتوبة']])->assertSessionHasNoErrors();

    $entry = Edit::updatedEntry(AuditLogName::Correspondence->value);
    expect($entry->subject_id)->toBe($letter->id)
        ->and($entry->causer_id)->toBe($this->user->id)
        ->and($entry->attribute_changes['old'])->toEqual(['reason' => 'مرض', 'task_title' => ''])
        ->and($entry->attribute_changes['attributes'])->toEqual(['reason' => 'فقر', 'task_title' => 'صفة مكتوبة']);
    $logged = (string) json_encode([$entry->properties, $entry->attribute_changes], JSON_UNESCAPED_UNICODE);
    expect($logged)->not->toContain($line->full_name)->not->toContain($line->national_id)->not->toContain($line->phone);
});

it('logs only how many roles of a group letter changed', function () {
    $letter = editableLetter($this, Corr::study(), Corr::study(), Corr::study());
    [$first, $second, $third] = studyLines($letter);

    saveLetter($this, $letter, ['roles' => [$first->id => 'صفة أولى', $second->id => 'صفة ثانية', $third->id => null]])
        ->assertSessionHasNoErrors();

    $entry = Activity::query()->where('log_name', AuditLogName::Correspondence->value)->where('event', 'updated')->sole();
    expect($entry->properties['roles_changed'])->toBe(2)
        ->and($entry->properties->has('person_fields'))->toBeFalse()
        ->and((string) json_encode($entry->attribute_changes, JSON_UNESCAPED_UNICODE))->not->toContain('صفة');
});
