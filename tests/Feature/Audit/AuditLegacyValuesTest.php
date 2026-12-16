<?php

use App\Enums\AuditSubjectType;
use App\Services\Audit\AuditChangeTranslator;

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
