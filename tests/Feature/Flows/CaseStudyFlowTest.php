<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Committee;
use App\Models\Person;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Services\Lookups\LookupMapCache;
use App\Services\Pdf\CaseStudyLetterRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks a case study from creation to disbursement and the audit trail holds every step', function () {
    $person = Person::factory()->create(['gender' => null, 'marital_status' => null]);
    $user = Form::user([
        'persons.view', 'case_studies.view', 'case_studies.create', 'case_studies.print',
        'disbursements.view', 'disbursements.approve',
    ]);
    $storageBefore = StorageSnapshot::files();

    $this->actingAs($user)->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]))
        ->assertSessionHasNoErrors();
    $study = CaseStudy::query()->firstOrFail();
    expect($study->status)->toBe(CaseStudyStatus::Pending);

    $this->get(route('case-studies.show', $study))->assertOk();

    $letter = $this->get(route('case-studies.letter', $study))->assertOk();
    expect($letter->headers->get('Content-Type'))->toContain('application/pdf')
        ->and(substr($letter->streamedContent(), 0, 5))->toBe('%PDF-');

    $this->postJson(route('disbursements.approve', $study), ['amount' => '150.50', 'currency' => 'USD'])->assertRedirect();
    expect($study->fresh()->status)->toBe(CaseStudyStatus::Disbursed);

    $caseStudyEvents = Activity::query()->where('log_name', AuditLogName::CaseStudy->value)->orderBy('id')->pluck('event')->all();
    $exportEvents = Activity::query()->where('log_name', AuditLogName::Export->value)->pluck('event')->all();
    // One Person Updated event: the form's person edit is audited once, and neither the letter nor the disbursement adds another.
    expect($caseStudyEvents)->toBe([AuditEvent::Created->value, AuditEvent::StatusChanged->value])
        ->and($exportEvents)->toBe([AuditEvent::Exported->value])
        ->and(Activity::query()->where('log_name', AuditLogName::Person->value)->where('event', AuditEvent::Updated->value)->count())->toBe(1)
        ->and(StorageSnapshot::files())->toBe($storageBefore);
});

it('walks a study sent by a committee: the letter leaves the sender out, the study page shows it, then edit it to other and filter by it', function () {
    app(LookupMapCache::class)->forgetAll();
    $committee = Committee::factory()->create(['name' => 'لجنة التدفق التجريبية', 'name_normalized' => 'لجنة التدفق التجريبية']);
    $person = Person::factory()->create(['gender' => null, 'marital_status' => null]);
    $user = Form::user(['persons.view', 'case_studies.view', 'case_studies.create', 'case_studies.update', 'case_studies.print']);

    $this->actingAs($user)->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name], ['sender_type' => 'committee', 'sender_committee_id' => $committee->id, 'sender_name' => null]))
        ->assertSessionHasNoErrors();
    $study = CaseStudy::query()->firstOrFail();

    $sender = fn () => $this->get(route('case-studies.show', $study));
    $html = app(CaseStudyLetterRenderer::class)->html(app(CaseStudyLetterService::class)->data($study));
    expect($html)->not->toContain('لجنة التدفق التجريبية');
    $this->get(route('case-studies.letter', $study))->assertOk();
    $sender()->assertInertia(fn ($page) => $page->where('study.sender', 'لجنة التدفق التجريبية'));

    $committee->update(['name' => 'اسم آخر للجنة', 'name_normalized' => 'اسم آخر للجنة']);
    app(LookupMapCache::class)->forgetAll();
    $sender()->assertInertia(fn ($page) => $page->where('study.sender', 'لجنة التدفق التجريبية'));

    $this->put(route('case-studies.update', $study), [
        'family_size' => '5', 'housing_type' => 'owned', 'case_description' => 'وصف الحالة',
        'sender_type' => 'other', 'sender_name' => 'جهة التدفق الأخرى',
    ])->assertSessionHasNoErrors();
    $sender()->assertInertia(fn ($page) => $page->where('study.sender', 'جهة التدفق الأخرى'));

    $this->get(route('case-studies.index', ['sender' => 'other']))
        ->assertInertia(fn ($page) => $page->has('studies.data', 1)->where('studies.data.0.id', $study->id));
    $this->get(route('case-studies.index', ['sender' => (string) $committee->id]))
        ->assertInertia(fn ($page) => $page->has('studies.data', 0));
});
