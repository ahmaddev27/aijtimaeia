<?php

namespace App\Http\Requests\ExternalCases;

use App\Services\CaseStudies\CaseStudyFieldRules;

/** «تم الصرف» for a humanitarian case: the amount and currency are the case's own, only the budget line («البند») is chosen. */
class DisburseExternalCaseRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'disburse';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CaseStudyFieldRules::budgetLineRules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return CaseStudyFieldRules::attributes();
    }

    /** The fund to charge, or null for the case's own governorate. */
    public function budgetFundId(): ?int
    {
        $id = $this->validated('budget_fund_id');

        return $id === null ? null : (int) $id;
    }

    /** The governorate whose line to charge instead of the case's own, or null for the default. */
    public function budgetGovernorateId(): ?int
    {
        $id = $this->validated('budget_governorate_id');

        return $id === null ? null : (int) $id;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return CaseStudyFieldRules::budgetLineMessages();
    }
}
