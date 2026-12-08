<?php

namespace App\Http\Requests\ExternalCases;

use App\Services\ExternalCases\ExternalCaseFieldRules;

class UpdateExternalCaseRequest extends EditExternalCaseRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ExternalCaseFieldRules::caseRules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ExternalCaseFieldRules::attributes();
    }

    /** @return array<string, mixed> */
    public function fields(): array
    {
        return $this->validated();
    }
}
