<?php

namespace App\Http\Requests\ExternalCases;

use App\Services\ExternalCases\ExternalCaseDeletionService;
use App\Support\OwnOriginReferer;
use Illuminate\Validation\Rule;

/**
 * The delete asks where to land (the list the user deleted from with `return=list`, or the plain list) and for the
 * reason. Whether a reason is required depends on the status, which the service reads under the row lock.
 */
class DestroyExternalCaseRequest extends ExternalCaseRequest
{
    public const RETURN_LIST = 'list';

    protected function ability(): string
    {
        return 'delete';
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'return' => ['nullable', Rule::in([self::RETURN_LIST])],
            'reason' => ['nullable', 'string', 'max:'.ExternalCaseDeletionService::REASON_MAX],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.max' => __('external_cases.delete.reason_max', ['max' => ExternalCaseDeletionService::REASON_MAX])];
    }

    /** The list with the filters and page the delete was made from, rebuilt from a same-origin Referer only. */
    public function landingUrl(): string
    {
        $plain = route('external-cases.index', absolute: false);

        return $this->validated('return') === self::RETURN_LIST
            ? OwnOriginReferer::url($this, '#^/external-cases$#', $plain)
            : $plain;
    }
}
