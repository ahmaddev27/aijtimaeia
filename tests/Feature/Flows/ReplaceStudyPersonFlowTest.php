<?php

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Governorate;
use App\Models\Person;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(fn () => FakeViteManifest::remove());

it('walks a back-dated study through its payment and letter to another person', function () {
    $this->travelTo(Edit::local('2026-12-26 10:00:00'));
    $governorate = Governorate::factory()->create();
    $state = ['gender' => 'male', 'marital_status' => 'married', 'governorate_id' => $governorate->id];
    $old = Person::factory()->create(['full_name' => 'اسم تجريبي أول', ...$state]);
    $new = Person::factory()->create(['full_name' => 'اسم تجريبي بديل', ...$state]);
    $clerk = Edit::editor([...Edit::MONEY, 'persons.view', 'case_studies.create', 'correspondences.view', 'correspondences.create']);

    $this->actingAs($clerk)
        ->post(route('case-studies.store'), Form::body($old->id, ['full_name' => $old->full_name], ['study_date' => '2026-12-01']))
        ->assertSessionHasNoErrors();
    $study = CaseStudy::query()->sole();
    $this->post(route('disbursements.approve', $study->id), ['amount' => '100', 'currency' => 'ILS', 'disbursed_on' => '2026-12-03'])
        ->assertSessionHasNoErrors();
    $letter = Edit::letter($clerk, $study->fresh());

    $this->put(route('case-studies.person.update', $study->id), ['person_id' => $new->id, 'seen_person_id' => $old->id])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('case-studies.edit', $study->id));

    $fresh = $study->fresh();
    expect($fresh->person_id)->toBe($new->id)
        ->and($fresh->status)->toBe(CaseStudyStatus::Disbursed)
        ->and($fresh->amount)->toBe('100.00')
        ->and($fresh->letter_date->toDateString())->toBe('2026-12-01')
        ->and(Edit::paidAt($study))->toBe(Edit::stored('2026-12-03 12:00:00'))
        ->and(Edit::line($letter, $study)->full_name)->toBe('اسم تجريبي بديل')
        ->and(Edit::row($letter)['outgoing_number'])->toBe($letter->outgoing_number);

    $this->get(route('case-studies.show', $study->id))
        ->assertInertia(fn (Assert $page) => $page->where('study.disbursement.at', '03-12-2026'));
    $this->get(route('correspondences.pdf', $letter->id))->assertOk();
});
