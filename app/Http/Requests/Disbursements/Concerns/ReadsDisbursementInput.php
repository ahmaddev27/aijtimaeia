<?php

namespace App\Http\Requests\Disbursements\Concerns;

use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Support\NumericText;

/**
 * The money fields of a disbursement (amount, currency, «البند») as the approval and the repeat requests read them,
 * so both prepare and read them the same way. The using request supplies the rules.
 */
trait ReadsDisbursementInput
{
    /** The validated amount with exactly two decimals, so the column and the audit hold the same string. */
    public function amount(): string
    {
        return number_format((float) $this->validated('amount'), 2, '.', '');
    }

    /** The fund to charge, or null for the study's own governorate. */
    public function budgetFundId(): ?int
    {
        $id = $this->validated('budget_fund_id');

        return $id === null ? null : (int) $id;
    }

    /** The governorate whose line to charge instead of the record's own, or null for the default. */
    public function budgetGovernorateId(): ?int
    {
        $id = $this->validated('budget_governorate_id');

        return $id === null ? null : (int) $id;
    }

    public function currency(): string
    {
        return (string) $this->validated('currency');
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return CaseStudyFieldRules::attributes();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return CaseStudyFieldRules::budgetLineMessages();
    }

    /** Numbers typed with Arabic-Indic digits are accepted (FR-CS-01). */
    protected function prepareForValidation(): void
    {
        is_string($this->input('amount')) && $this->merge([
            'amount' => str_replace(['٫', '٬', ','], ['.', '', ''], NumericText::prepare(trim($this->input('amount')))),
        ]);
    }
}
