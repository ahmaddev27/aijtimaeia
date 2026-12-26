<?php

use App\Enums\ExternalCaseStatus;
use App\Models\Correspondence;
use App\Models\ExternalCase;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks a humanitarian case from its batch to its letter, its reprint, and a new letter after a repeated disbursement', function () {
    Corr::recipient();
    $governorate = Governorate::factory()->create();
    $clerk = Ext::user(['external_cases.view', 'external_cases.create', 'external_cases.batch'], $governorate);
    $committee = Ext::user([
        'external_cases.view', 'disbursements.view', 'disbursements.approve', 'disbursements.revert',
        'correspondences.view', 'correspondences.create',
    ], $governorate);
    $payload = Ext::payload($governorate, ['case_description' => 'يعاني من مرض مزمن']);

    $this->actingAs($clerk)->post(route('external-cases.store'), $payload)->assertSessionHasNoErrors();
    $case = ExternalCase::query()->sole();
    $this->post(route('external-case-batches.store'), ['case_ids' => [$case->id]])->assertSessionHasNoErrors();

    // In a batch: the list offers the way to the approval screen, and no letter.
    $this->actingAs($committee)->get(route('external-cases.index'))->assertInertia(fn (Assert $page) => $page
        ->where('cases.data.0.send_mode', 'disburse')->where('cases.data.0.correspondence', null));
    $this->post(route('external-cases.correspondence.store', $case))
        ->assertSessionHasErrors(['external_case' => __('correspondences.errors.external_unavailable')]);

    $this->post(route('external-disbursements.approve', $case))->assertRedirect();
    $list = route('external-cases.index', ['status' => 'disbursed']);
    $response = $this->from($list)->post(route('external-cases.correspondence.store', $case));
    $first = Correspondence::query()->sole();
    $response->assertRedirect(route('correspondences.edit', $first->id));

    expect($first->reason)->toBe('مرض مزمن')->and($first->kind->value)->toBe('individual');
    $this->get($list)->assertInertia(fn (Assert $page) => $page
        ->where('cases.data.0.correspondence.id', $first->id)->where('cases.data.0.send_mode', 'create'));
    expect(substr($this->get(route('correspondences.pdf', $first))->assertOk()->streamedContent(), 0, 5))->toBe('%PDF-');
    $this->post(route('external-cases.correspondence.store', $case))->assertSessionHasErrors('external_case');
    expect(Correspondence::query()->count())->toBe(1);

    // The admin reverts and the committee disburses again: the old letter no longer counts, so a new one may be made.
    $this->travel(5)->seconds();
    $this->post(route('external-disbursements.revert', $case), ['reason' => 'تصحيح خطأ'])->assertRedirect();
    expect($case->fresh()->status)->toBe(ExternalCaseStatus::InBatch);
    $this->post(route('external-disbursements.approve', $case))->assertRedirect();
    $this->post(route('external-cases.correspondence.store', $case))->assertSessionHasNoErrors();

    $second = Correspondence::query()->latest('id')->first();
    expect(Correspondence::query()->count())->toBe(2)->and($second->outgoing_number)->toBe($first->outgoing_number + 1);
    $this->get($list)->assertInertia(fn (Assert $page) => $page->where('cases.data.0.correspondence.id', $second->id));
    $this->get(route('correspondences.index'))->assertInertia(fn (Assert $page) => $page->has('correspondences.data', 2));
    expect(Activity::query()->where('log_name', 'correspondence')->where('event', 'created')->count())->toBe(2);
});
