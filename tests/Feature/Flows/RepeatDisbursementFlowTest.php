<?php

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Services\CaseStudies\CaseStudyLetterService;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks a study from creation and disbursement to a repeat with another amount and its letter, which lists the earlier one', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-10 10:00:00', BusinessTime::zone()));
    $person = Person::factory()->create(['gender' => null, 'marital_status' => null]);
    $user = Form::user(['persons.view', 'case_studies.view', 'case_studies.create', 'case_studies.print', 'disbursements.view', 'disbursements.approve']);
    $this->actingAs($user);

    $this->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]))->assertSessionHasNoErrors();
    $first = CaseStudy::query()->firstOrFail();
    $this->postJson(route('disbursements.approve', $first), ['amount' => '150.00', 'currency' => 'USD'])->assertRedirect();

    $this->get(route('case-studies.show', $first))
        ->assertInertia(fn ($page) => $page->where('repeat.mode', 'dialog')->where('repeat.source.amount', '150.00')->where('repeat.disbursed_count', 1));

    $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', BusinessTime::zone()));
    $this->post(route('case-studies.repeat', $first), ['amount' => '90.00', 'currency' => 'ILS', 'seen_disbursements' => 1])->assertSessionHasNoErrors();
    $second = CaseStudy::query()->where('id', '!=', $first->id)->sole();

    expect($second->status)->toBe(CaseStudyStatus::Disbursed)
        ->and($second->amount)->toBe('90.00')
        ->and($first->fresh()->amount)->toBe('150.00')
        ->and($second->case_description)->toBe($first->case_description);
    expect(app(CaseStudyLetterService::class)->data($second)->previousLetters)->toHaveCount(1);

    $letter = $this->get(route('case-studies.letter', $second))->assertOk();
    expect(substr($letter->streamedContent(), 0, 5))->toBe('%PDF-');
});
