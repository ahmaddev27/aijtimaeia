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
