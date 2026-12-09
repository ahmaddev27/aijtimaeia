<?php

namespace App\Services\Governorate\Cases;

/**
 * The columns of the governorate's own Excel template (#263): the manual form's fields. The person's other data is
 * read from the registry, so the template asks only for what the registry may lack (gender, marital status) and for
 * the name and phone to compare with it. The order in the file is free; `CaseImportColumns` matches the headers.
 */
final class GovernorateCaseColumns
{
    /** @var list<string> keys of `CaseImportColumns::HEADERS` */
    public const KEYS = [
        'national_id', 'full_name', 'gender', 'marital_status', 'phone_primary', 'task_title',
        'family_size', 'housing_type', 'housing_condition', 'rent_amount', 'rent_currency', 'case_description',
    ];

    /** @var list<string> */
    public const REQUIRED = ['national_id', 'family_size', 'housing_type', 'case_description'];
}
