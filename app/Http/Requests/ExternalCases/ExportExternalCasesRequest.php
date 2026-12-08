<?php

namespace App\Http\Requests\ExternalCases;

use App\Models\ExternalCase;

/** The list's filters for the Excel export: authorized by ExternalCasePolicy::export (permission and a governorate scope). */
class ExportExternalCasesRequest extends ExternalCaseIndexRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('export', ExternalCase::class) ?? false;
    }
}
