<?php

use App\Enums\CaseStudyStatus;

// SRS section 7, one row per ordered pair of the three states.
it('allows exactly the transitions of the status table', function (CaseStudyStatus $from, CaseStudyStatus $to, bool $allowed) {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with([
    'pending to pending' => [CaseStudyStatus::Pending, CaseStudyStatus::Pending, false],
    'pending to disbursed' => [CaseStudyStatus::Pending, CaseStudyStatus::Disbursed, true],
    'pending to rejected' => [CaseStudyStatus::Pending, CaseStudyStatus::Rejected, true],
    'disbursed to pending' => [CaseStudyStatus::Disbursed, CaseStudyStatus::Pending, true],
    'disbursed to disbursed' => [CaseStudyStatus::Disbursed, CaseStudyStatus::Disbursed, false],
    'disbursed to rejected' => [CaseStudyStatus::Disbursed, CaseStudyStatus::Rejected, false],
    'rejected to pending' => [CaseStudyStatus::Rejected, CaseStudyStatus::Pending, true],
    'rejected to disbursed' => [CaseStudyStatus::Rejected, CaseStudyStatus::Disbursed, false],
    'rejected to rejected' => [CaseStudyStatus::Rejected, CaseStudyStatus::Rejected, false],
]);

it('lets a pending and a disbursed study be edited, never a rejected one', function (CaseStudyStatus $status, bool $editable) {
    expect($status->isEditable())->toBe($editable);
})->with([
    'pending' => [CaseStudyStatus::Pending, true],
    'disbursed' => [CaseStudyStatus::Disbursed, true],
    'rejected' => [CaseStudyStatus::Rejected, false],
]);
