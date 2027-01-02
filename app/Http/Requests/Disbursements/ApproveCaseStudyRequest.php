<?php

namespace App\Http\Requests\Disbursements;

use App\Enums\Permission;
use App\Http\Requests\Disbursements\Concerns\ReadsDisbursementInput;
use App\Services\CaseStudies\CaseStudyFieldRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** «تم الصرف»: the amount and its currency are entered here, in the same request as the status change. */
class ApproveCaseStudyRequest extends FormRequest
{
    use ReadsDisbursementInput;

    public const FROM_STUDY = 'study';

    public function authorize(): bool
    {
        return true; // the route permission middleware and CaseStudyPolicy decide
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        // `from` lets the study page (#280) stay on its own page after the approval.
        return CaseStudyFieldRules::disbursementRules() + [
            // A request without a day is a payment made today.
            'disbursed_on' => ['nullable', ...array_diff(CaseStudyFieldRules::disbursedOnRules(), ['required'])],
            'from' => ['nullable', Rule::in([self::FROM_STUDY])],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return CaseStudyFieldRules::budgetLineMessages() + CaseStudyFieldRules::disbursedOnMessages();
    }

    public function disbursedOn(): ?string
    {
        return $this->validated('disbursed_on');
    }

    /** The study page is the way back only for a user who may open it; the approval is already saved, so no 403 here. */
    public function fromStudyPage(): bool
    {
        return $this->validated('from') === self::FROM_STUDY
            && ($this->user()?->can(Permission::CaseStudiesView->value) ?? false);
    }
}
