<?php

namespace App\Http\Requests\Reports;

use App\Enums\Permission;
use App\Services\Reports\CaseStudyReportFilters;
use Illuminate\Foundation\Http\FormRequest;

/** The filters of the case-study and disbursement reports; only the first one reads a status. */
class CaseStudyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::ReportsView->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return CaseStudyReportFilters::rules(withStatus: $this->routeIs('reports.case-studies'));
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('reports_cases.attributes');
    }

    public function filters(): CaseStudyReportFilters
    {
        return CaseStudyReportFilters::fromInput($this->validated());
    }
}
