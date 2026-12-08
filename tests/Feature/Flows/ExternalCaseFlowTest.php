<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\ExternalCase;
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
