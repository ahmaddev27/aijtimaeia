<?php

namespace App\Services\Import\CaseStudies;

use App\Support\NationalIdResult;

/** One row of the file after its cells were converted; `issues` holds the errors found so far. */
final readonly class CaseImportRow
{
    /**
     * @param  array<string, mixed>  $person  the person's columns the row has a value for (lookups as ids)
     * @param  array<string, mixed>  $study  the case-study template: amount, currency, budget_fund_id, budget_governorate_id; the governorate's template: task_title, family_size, housing_type, housing_condition, rent_amount, rent_currency, case_description
     * @param  list<CaseImportIssue>  $issues
     * @param  array{sender_type: string, sender_committee_id: int|null, sender_name: string}|null  $sender  the sending party of the row; null for the governorate's file, which has no such column
     * @param  string|null  $senderKind  how the sender was understood for the check: committee, governorate or other
     */
    public function __construct(
        public int $number,
        public NationalIdResult $id,
        public array $person,
        public array $study,
        public array $issues,
        public ?array $sender = null,
        public ?string $senderKind = null,
    ) {}
}
