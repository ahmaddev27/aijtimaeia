<?php

namespace App\Http\Requests\CaseStudies;

use App\Support\OwnOriginReferer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The delete asks nothing but where to land: the list the user deleted from (`return=list`), or the plain list. */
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
        return ['return' => ['nullable', Rule::in([self::RETURN_LIST])]];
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
