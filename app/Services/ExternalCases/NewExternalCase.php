<?php

namespace App\Services\ExternalCases;

use App\Enums\IdStatus;

/** What the entry form submits, already validated: the person's fields and the fields of the request itself. */
final readonly class NewExternalCase
{
    /**
     * @param  array<string, mixed>  $person  the columns of the external person the form fills (ExternalCaseFieldRules::PERSON_FIELDS)
     * @param  array<string, mixed>  $case  the columns of the request (ExternalCaseFieldRules::caseRules())
     */
    public function __construct(
        public string $nationalId,
        public IdStatus $idStatus,
        public array $person,
        public array $case,
    ) {}
}
