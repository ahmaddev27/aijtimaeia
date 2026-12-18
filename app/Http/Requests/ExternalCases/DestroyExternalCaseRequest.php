<?php

namespace App\Http\Requests\ExternalCases;

use App\Support\OwnOriginReferer;
use Illuminate\Validation\Rule;

/** The delete asks nothing but where to land: the list the user deleted from (`return=list`), or the plain list. */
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
        return ['return' => ['nullable', Rule::in([self::RETURN_LIST])]];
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
