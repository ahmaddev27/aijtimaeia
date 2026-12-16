<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Models\User;
use App\Services\Audit\AuditChangeTranslator;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditRowPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;

uses(RefreshDatabase::class);

it('still reads the removed humanitarian stages of old audit entries in Arabic', function (string $stored, string $label) {
    expect(app(AuditChangeTranslator::class)->value('status', $stored, AuditSubjectType::ExternalCase))->toBe($label);
})->with([
    ['pending_governorate', 'بانتظار المحافظة'],
    ['governorate_declined', 'غير معتمد من المحافظة'],
    ['governorate_approved', 'معتمدة'],
]);

it('still reads the removed permission of old role entries in Arabic, and any other unknown name as it is', function () {
    $translator = app(AuditChangeTranslator::class);

    expect($translator->detail('granted', ['external_cases.review'], AuditSubjectType::Role))->toBe('اعتماد المحافظة للحالة')
        ->and($translator->detail('revoked', ['external_cases.unknown'], AuditSubjectType::Role))->toBe('external_cases.unknown');
});

it('still reads the removed two-factor events and their exemption detail of old user entries in Arabic', function (AuditEvent $event, array $properties, array $details) {
    $user = User::factory()->create();
    app(AuditLogger::class)->event(AuditLogName::User, $event, $user, $properties);

    $row = app(AuditRowPresenter::class)->forScreen(Activity::query()->latest('id')->firstOrFail());

    expect($row['event'])->toBe($event->label())->not->toBe($event->value)
        ->and($row['details'])->toBe($details);
})->with([
    'reset' => [AuditEvent::TwoFactorReset, [], []],
    'exempted' => [AuditEvent::TwoFactorExempted, ['exempt' => true], ['معفى: نعم']],
]);
