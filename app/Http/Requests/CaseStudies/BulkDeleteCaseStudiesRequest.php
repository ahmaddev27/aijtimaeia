<?php

namespace App\Http\Requests\CaseStudies;

use App\Services\CaseStudies\BulkCaseStudyDeletionService;
use App\Services\CaseStudies\CaseStudyDeletionService;
use App\Support\OwnOriginReferer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The studies to delete and the one reason. Whether a reason is needed depends on the statuses, which the service
 * reads under the row locks; the permission to delete a disbursed study is checked there too, for each study.
 */
class BulkDeleteCaseStudiesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:'.BulkCaseStudyDeletionService::MAX_STUDIES],
            'ids.*' => ['integer', 'min:1', 'distinct', Rule::exists('case_studies', 'id')->whereNull('deleted_at')],
            'reason' => ['nullable', 'string', 'max:'.CaseStudyDeletionService::REASON_MAX],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'ids.required' => __('case_studies.bulk_delete.none_selected'),
            'ids.min' => __('case_studies.bulk_delete.none_selected'),
            'ids.max' => __('case_studies.bulk_delete.too_many', ['max' => BulkCaseStudyDeletionService::MAX_STUDIES]),
            'ids.*.exists' => __('case_studies.bulk_delete.missing'),
            'reason.max' => __('case_studies.delete.reason_max', ['max' => CaseStudyDeletionService::REASON_MAX]),
        ];
    }

    /** @return list<int> */
    public function studyIds(): array
    {
        return array_map('intval', (array) $this->validated('ids'));
    }

    /** The list with the filters, sorting and page the delete was made from, rebuilt from a same-origin Referer only. */
    public function landingUrl(): string
    {
        return OwnOriginReferer::url($this, '#^/case-studies$#', route('case-studies.index', absolute: false));
    }

    public function reason(): ?string
    {
        $reason = $this->validated('reason');

        return is_string($reason) ? $reason : null;
    }
}
