<?php

namespace App\Http\Requests\CaseStudies;

use App\Services\CaseStudies\CaseStudyDeletionService;
use App\Support\OwnOriginReferer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The delete asks where to land (the list the user deleted from with `return=list`, or the plain list) and for the
 * reason. Whether a reason is required depends on the status, which the service reads under the row lock.
 */
class DestroyCaseStudyRequest extends FormRequest
{
    public const RETURN_LIST = 'list';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'return' => ['nullable', Rule::in([self::RETURN_LIST])],
            'reason' => ['nullable', 'string', 'max:'.CaseStudyDeletionService::REASON_MAX],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.max' => __('case_studies.delete.reason_max', ['max' => CaseStudyDeletionService::REASON_MAX])];
    }

    /** The list with the filters, sorting and page the delete was made from, rebuilt from a same-origin Referer only. */
    public function landingUrl(): string
    {
        $plain = route('case-studies.index', absolute: false);

        return $this->validated('return') === self::RETURN_LIST
            ? OwnOriginReferer::url($this, '#^/case-studies$#', $plain)
            : $plain;
    }
}
