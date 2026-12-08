<?php

namespace App\Services\Intake;

/** The validated fields of the public form: the person's own and the case study's, by the names of the columns. */
final readonly class MemberRequestData
{
    /** The form's fields that describe the person; the rest describe the case. */
    public const PERSON_FIELDS = ['full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary'];

    /** @param  array<string, mixed>  $fields */
    public function __construct(public array $fields) {}
}
