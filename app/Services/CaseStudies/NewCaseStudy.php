<?php

namespace App\Services\CaseStudies;

use App\Models\CaseStudy;

/**
 * What the create form submits, already validated: the person's fields (a null id means a person entered by hand)
 * and the fields of the study itself.
 */
final readonly class NewCaseStudy
{
    /**
     * @param  array<string, mixed>  $person  the person's fields from CaseStudyFieldRules::PERSON_FIELDS, plus `national_id`
     * @param  array<string, mixed>  $study  the columns of the study from CaseStudyFieldRules::studyRules()
     * @param  CaseStudy|null  $repeatOf  the disbursed study a «صرف جديد» copies: its committee keeps the printed name and the created audit entry names it
     * @param  string|null  $studyDate  the `Y-m-d` day picked for the study, null for today
     */
    public function __construct(
        public ?int $personId,
        public array $person,
        public array $study,
        public ?CaseStudy $repeatOf = null,
        public ?string $studyDate = null,
    ) {}
}
