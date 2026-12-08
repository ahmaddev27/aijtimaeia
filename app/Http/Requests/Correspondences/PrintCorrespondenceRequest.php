<?php

namespace App\Http\Requests\Correspondences;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class PrintCorrespondenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesView->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }

    /** The route constraint `whereNumber` guarantees digits; an unknown id answers 404 from the document service. */
    public function correspondenceId(): int
    {
        return (int) $this->route('correspondence');
    }
}
