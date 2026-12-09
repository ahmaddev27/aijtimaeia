<?php

namespace App\Http\Requests\Disbursements;

use App\Enums\Permission;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** «تم الصرف»: the amount and its currency are entered here, in the same request as the status change. */
class ApproveCaseStudyRequest extends FormRequest
{
    public const FROM_STUDY = 'study';

    public function authorize(): bool
    {
        return true; // the route permission middleware and CaseStudyPolicy decide
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        // `from` lets the study page (#280) stay on its own page after the approval.
        return CaseStudyFieldRules::disbursementRules() + ['from' => ['nullable', Rule::in([self::FROM_STUDY])]];
    }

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

    /** The study page is the way back only for a user who may open it; the approval is already saved, so no 403 here. */
    public function fromStudyPage(): bool
    {
        return $this->validated('from') === self::FROM_STUDY
            && ($this->user()?->can(Permission::CaseStudiesView->value) ?? false);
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

    /** Numbers typed with Arabic-Indic digits are accepted (FR-CS-01). */
    protected function prepareForValidation(): void
    {
        is_string($this->input('amount')) && $this->merge([
            'amount' => str_replace(['٫', '٬', ','], ['.', '', ''], NumericText::prepare(trim($this->input('amount')))),
        ]);
    }
}
