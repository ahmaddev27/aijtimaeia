<?php

namespace App\Services\Import\CaseStudies;

use App\Support\NationalIdResult;

/** One row of the file after its cells were converted; `issues` holds the errors found so far. */
final readonly class CaseImportRow
{
    /**
     * @param  array<string, mixed>  $person  the person's columns the row has a value for (lookups as ids)
     * @param  array<string, mixed>  $study  task_title, family_size, housing_type, housing_condition, rent_amount, rent_currency, case_description
     * @param  list<CaseImportIssue>  $issues
     */
    public function __construct(
        public int $number,
        public NationalIdResult $id,
        public array $person,
        public array $study,
        public array $issues,
    ) {}
}
