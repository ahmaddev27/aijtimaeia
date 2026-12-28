<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\CaseStudy;
use App\Models\CaseStudyImport;
use App\Models\Person;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(function () {
    FakeViteManifest::remove();
    Book::cleanup();
});

it('walks an import from the template to the printed letter and the audit trail', function () {
    $user = Form::user(['case_studies.import', 'case_studies.view', 'case_studies.print', 'persons.create']);
    $known = Person::factory()->create(['gender' => null, 'marital_status' => null]);
    $storage = StorageSnapshot::files();

    $this->actingAs($user)->get(route('case-studies.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.import', true));
    $this->get(route('case-studies.import.template'))->assertOk()->streamedContent();
    $this->get(route('case-studies.import.create'))->assertOk();

    $file = Book::upload([
        Book::row(Book::newPerson(['national_id' => $known->national_id, 'full_name' => $known->full_name])),
        Book::row(Book::newPerson()),
    ]);

    $hash = $this->withHeader('Accept', 'application/json')
        ->post(route('case-studies.import.preview'), Book::checkFields($file))
        ->assertOk()->assertJsonPath('ok', true)->json('file_sha256');

    $this->post(route('case-studies.import.store'), Book::storeFields($file, hash: $hash))
        ->assertRedirect(route('case-studies.import.create'));
    $this->get(route('case-studies.import.create'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('result.count', 2)->has('result.first_number')->has('result.last_number'));

    $import = CaseStudyImport::query()->firstOrFail();
    $this->get(route('case-studies.index', ['import_id' => $import->id]))
        ->assertInertia(fn (Assert $page) => $page->where('studies.total', 2));

    $study = CaseStudy::query()->where('import_id', $import->id)->orderBy('outgoing_number')->firstOrFail();
    $letter = $this->get(route('case-studies.letter', $study))->assertOk();

    expect(substr($letter->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->where('event', AuditEvent::Created->value)->count())->toBe(2)
        ->and(Activity::query()->where('event', AuditEvent::Imported->value)->count())->toBe(1)
        ->and(Activity::query()->where('log_name', AuditLogName::Export->value)->count())->toBe(2)
        ->and(StorageSnapshot::files())->toBe($storage);

    // The same file again: nothing is added in the same month, and it passes once its studies are deleted.
    $this->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), Book::checkFields($file))
        ->assertOk()->assertJsonPath('ok', false)->assertJsonCount(2, 'errors');
    CaseStudy::query()->where('import_id', $import->id)->get()->each->delete();
    $this->withHeader('Accept', 'application/json')->post(route('case-studies.import.preview'), Book::checkFields($file))
        ->assertOk()->assertJsonPath('ok', true);
});
