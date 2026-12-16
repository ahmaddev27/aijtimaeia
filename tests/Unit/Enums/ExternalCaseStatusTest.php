<?php

use App\Enums\ExternalCaseStatus;

it('labels every status in Arabic as the design says', function () {
    expect(ExternalCaseStatus::GovernorateApproved->label())->toBe('معتمدة')
        ->and(ExternalCaseStatus::InBatch->label())->toBe('بالكشف')
        ->and(ExternalCaseStatus::Disbursed->label())->toBe('تم الصرف')
        ->and(ExternalCaseStatus::Rejected->label())->toBe('مرفوضة');
});

it('stores the statuses under their snake_case keys', function () {
    expect(array_map(fn (ExternalCaseStatus $s): string => $s->value, ExternalCaseStatus::cases()))->toBe([
        'governorate_approved', 'in_batch', 'disbursed', 'rejected',
    ]);
});

it('allows exactly the transitions of the design', function () {
    $allowed = [
        'governorate_approved' => ['in_batch'],
        'in_batch' => ['disbursed', 'rejected'],
        'disbursed' => ['in_batch'],
        'rejected' => ['in_batch'],
    ];

    foreach (ExternalCaseStatus::cases() as $from) {
        $reachable = array_values(array_map(
            fn (ExternalCaseStatus $to): string => $to->value,
            array_filter(ExternalCaseStatus::cases(), fn (ExternalCaseStatus $to): bool => $from->canTransitionTo($to)),
        ));

        expect($reachable)->toBe($allowed[$from->value]);
    }
});

it('refuses to stay where it is', function (ExternalCaseStatus $status) {
    expect($status->canTransitionTo($status))->toBeFalse();
})->with(ExternalCaseStatus::cases());

it('does not let a case skip the batch on its way to disbursement', function () {
    expect(ExternalCaseStatus::GovernorateApproved->canTransitionTo(ExternalCaseStatus::Disbursed))->toBeFalse()
        ->and(ExternalCaseStatus::InBatch->canTransitionTo(ExternalCaseStatus::GovernorateApproved))->toBeFalse();
});

it('has no decision stage any more, and the old stored values no longer map to a case', function () {
    expect(ExternalCaseStatus::tryFrom('pending_governorate'))->toBeNull()
        ->and(ExternalCaseStatus::tryFrom('governorate_declined'))->toBeNull();
});
