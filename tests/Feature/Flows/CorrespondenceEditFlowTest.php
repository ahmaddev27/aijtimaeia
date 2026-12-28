<?php

use App\Enums\AuditLogName;
use App\Models\Correspondence;
use App\Services\Correspondences\CorrespondenceDocumentService;
use App\Services\Pdf\CorrespondenceRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\CorrespondenceHelpers as Corr;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    Kit::seedFunds();
    Corr::recipient();
    $this->travelTo(Edit::local('2026-12-05 08:00:00'));
});
afterEach(fn () => FakeViteManifest::remove());

it('walks a study from its letter through its text, two prints and a later edit of the study', function () {
    $clerk = Edit::clerk();
    $study = Edit::paid('2026-12-05 09:00:00', state: ['case_description' => 'يعاني من مرض']);
    $this->travelTo(Edit::local('2026-12-05 09:20:00'));

    $created = $this->actingAs($clerk)->post(route('correspondences.store'), ['kind' => 'individual', 'study_ids' => [$study->id]]);
    $letter = Correspondence::query()->sole();
    $created->assertRedirect(route('correspondences.edit', $letter->id));

    $this->get(route('correspondences.edit', $letter->id))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('correspondences/edit')->where('letter.reason', 'مرض'));
    $lineId = Edit::line($letter, $study)->id;
    $this->put(route('correspondences.update', $letter->id), ['reason' => 'ظروف صحية صعبة', 'roles' => [$lineId => 'صفة مكتوبة']])
        ->assertRedirect(route('correspondences.edit', $letter->id));
    expect(substr($this->get(route('correspondences.pdf', $letter->id))->assertOk()->streamedContent(), 0, 5))->toBe('%PDF-');

    $this->put(route('correspondences.update', $letter->id))->assertSessionHasNoErrors();
    expect(substr($this->get(route('correspondences.pdf', $letter->id))->assertOk()->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(Edit::updatedCount(AuditLogName::Correspondence->value))->toBe(1);

    $this->travelTo(Edit::local('2026-12-05 11:00:00'));
    Edit::save($clerk, $study, Edit::money($clerk, $study, ['amount' => '150']), ['case_description' => 'يعاني من فقر'])
        ->assertSessionHas('status', __('case_studies.updated_letter', ['letter' => Edit::number($letter)]));

    $html = app(CorrespondenceRenderer::class)->html(app(CorrespondenceDocumentService::class)->data($letter->fresh()));
    expect($letter->fresh()->reason)->toBe('ظروف صحية صعبة')
        ->and(Edit::line($letter, $study)->task)->toBe('صفة مكتوبة')
        ->and(Edit::line($letter, $study)->amount)->toBe('150.00')
        ->and($html)->toContain('حيث أنه يمر بظروف صحية صعبة.')->not->toContain('صفة مكتوبة')
        ->and(Correspondence::query()->count())->toBe(1);
});
