<?php

namespace App\Http\Requests\Reports;

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Enums\Permission;
use App\Services\Reports\PersonReportFilters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
        return [
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'sector_id' => ['nullable', 'integer', 'min:1'],
            'committee_id' => ['nullable', 'integer', 'min:1'],
            'list' => ['nullable', Rule::in([PersonReportFilters::LIST_LEADERSHIP, PersonReportFilters::LIST_ALLOWANCE])],
            'type' => ['nullable', Rule::enum(DataReviewType::class)],
            'status' => ['nullable', Rule::enum(DataReviewStatus::class)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) trans('reports_persons.attributes');
    }

    public function filters(): PersonReportFilters
    {
        $data = $this->safe();

        return new PersonReportFilters(
            $this->id($data->input('governorate_id')),
            $this->id($data->input('sector_id')),
            $this->id($data->input('committee_id')),
            $data->input('list') ?: null,
            DataReviewType::tryFrom((string) $data->input('type')),
            DataReviewStatus::tryFrom((string) $data->input('status')),
        );
    }

    private function id(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }
}
