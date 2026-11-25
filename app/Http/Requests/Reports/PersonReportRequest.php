<?php

namespace App\Http\Requests\Reports;

use App\Enums\Permission;
use App\Services\Reports\PersonReportFilters;
use Illuminate\Foundation\Http\FormRequest;

/** The filters of the four persons reports; each report reads the ones that apply to it. */
class PersonReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::ReportsView->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return PersonReportFilters::rules();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('reports_persons.attributes');
    }

    public function filters(): PersonReportFilters
    {
        return PersonReportFilters::fromInput($this->safe()->all());
    }
}
