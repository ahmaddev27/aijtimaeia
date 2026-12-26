<?php

namespace App\Http\Requests\Correspondences;

use App\Enums\Permission;
use App\Support\OwnOriginReferer;
use Illuminate\Foundation\Http\FormRequest;

/** The page of one letter, where its text is checked before printing. */
class EditCorrespondenceRequest extends FormRequest
{
    /** The pages «رجوع» may lead back to. */
    private const CALLERS = '#^(?:/case-studies(?:/\d+)?|/external-cases(?:/\d+)?|/correspondences)$#';

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesCreate->value) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }

    public function correspondenceId(): int
    {
        return (int) $this->route('correspondence');
    }

    public function canPrint(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesView->value) ?? false;
    }

    public function back(): string
    {
        $fallback = route($this->canPrint() ? 'correspondences.index' : 'dashboard', absolute: false);

        return OwnOriginReferer::url($this, self::CALLERS, $fallback);
    }
}
