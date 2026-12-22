<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\ExternalCase;
use App\Models\ExternalCaseBatch;
use App\Models\Governorate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\ExternalCaseHelpers as Ext;
use Tests\Support\FakeViteManifest;
use Tests\Support\StorageSnapshot;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

it('walks an external case from creation to the letter and keeps other governorates out', function () {
    $first = Governorate::factory()->create();
    $second = Governorate::factory()->create();
    $clerk = Ext::clerk($first);
    $storageBefore = StorageSnapshot::files();

    $this->actingAs($clerk)->post(route('external-cases.store'), Ext::payload($first))->assertSessionHasNoErrors();
    $case = ExternalCase::query()->firstOrFail();

    $this->get(route('external-cases.show', $case))->assertOk();
    $this->get(route('external-cases.index'))->assertOk();
    $letter = $this->get(route('external-cases.letter', $case))->assertOk();
    expect($letter->headers->get('Content-Type'))->toContain('application/pdf')
        ->and(substr($letter->streamedContent(), 0, 5))->toBe('%PDF-')
        ->and(StorageSnapshot::files())->toBe($storageBefore);

    $outsider = Ext::clerk($second);
    $this->actingAs($outsider)->get(route('external-cases.show', $case))->assertForbidden();
    $this->get(route('external-cases.letter', $case))->assertForbidden();
    $this->get(route('external-cases.edit', $case))->assertForbidden();

    expect(Activity::query()->where('log_name', AuditLogName::ExternalCase->value)->pluck('event')->all())->toContain(AuditEvent::Created->value)
        ->and(Activity::query()->where('log_name', AuditLogName::Export->value)->count())->toBe(1);
});

it('deletes a disbursed case from its page: the reason is asked, the batch goes with its last case, the audit keeps the facts', function () {
    $governorate = Governorate::factory()->create();
    $clerk = Ext::user(['external_cases.view', 'external_cases.delete', 'disbursements.revert'], $governorate);
    $batch = ExternalCaseBatch::factory()->create(['governorate_id' => $governorate->id]);
    $case = ExternalCase::factory()->disbursed()->create(['governorate_id' => $governorate->id, 'batch_id' => $batch->id]);

    $this->actingAs($clerk)->get(route('external-cases.show', $case))->assertOk()->assertInertia(fn ($page) => $page->where('can.delete', true));
    $this->delete(route('external-cases.destroy', $case))->assertSessionHasErrors('reason');
    $this->delete(route('external-cases.destroy', $case), ['reason' => 'أُدخلت بالخطأ'])->assertRedirect(route('external-cases.index'));
    $this->get(route('external-cases.show', $case))->assertNotFound();

    $facts = Activity::query()->where('log_name', AuditLogName::ExternalCase->value)->where('event', AuditEvent::Deleted->value)->sole()->properties;
    expect(ExternalCaseBatch::query()->find($batch->id))->toBeNull()
        ->and($facts['reason'])->toBe('أُدخلت بالخطأ')
        ->and($facts['status'])->toBe('disbursed')
        ->and($facts['batch_deleted'])->toBeTrue();
});
