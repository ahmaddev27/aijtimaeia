<?php

namespace App\Services\Import\CaseStudies;

use App\Models\Person;

/** A row that passed the checks, with what the commit must do about its person. */
final readonly class CaseImportPlanRow
{
    /**
     * @param  Person|null  $person  the registry person, null when the row adds a new one
     * @param  array<string, mixed>  $personFields  a new person: every field of the row; a registry person: only the fields that were empty
     */
    public function __construct(
        public CaseImportRow $row,
        public ?Person $person,
        public array $personFields,
    ) {}
}
