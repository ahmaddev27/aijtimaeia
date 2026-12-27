<?php

namespace App\Http\Requests\SavedLists;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

/** The filters of one list's page. */
class ShowSavedListRequest extends FormRequest
{
    private const DEFAULT_PER_PAGE = 50;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:ok,differs,missing,choose'],
            'aid' => ['nullable', 'in:received,none'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100,200'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('saved_lists.attributes');
    }

    /** @return array{q: string|null, status: string|null, aid: string|null, per_page: int} */
    public function filters(): array
    {
        // Filtering by aid would tell who has studies to a user who may not see them.
        $seesAid = (bool) $this->user()?->can(Permission::CaseStudiesView->value);

        return [
            'q' => $this->validated('q'),
            'status' => $this->validated('status'),
            'aid' => $seesAid ? $this->validated('aid') : null,
            'per_page' => (int) ($this->validated('per_page') ?? self::DEFAULT_PER_PAGE),
        ];
    }
}
