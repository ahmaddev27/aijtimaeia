<?php

namespace App\Http\Requests\Disbursements;

use App\Http\Requests\Disbursements\Concerns\ReadsDisbursementInput;
use App\Services\CaseStudies\CaseStudyFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/** «صرف جديد»: only the money fields come from the user; everything else is copied from the earlier study. */
class RepeatCaseStudyRequest extends FormRequest
{
    use ReadsDisbursementInput;

    public function authorize(): bool
    {
        return true; // the route's permission middleware decides
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CaseStudyFieldRules::disbursementRules();
    }
}
