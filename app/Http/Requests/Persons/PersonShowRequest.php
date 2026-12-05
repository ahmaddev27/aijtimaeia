<?php

namespace App\Http\Requests\Persons;

use App\Enums\Permission;
use Illuminate\Foundation\Http\FormRequest;

class PersonShowRequest extends FormRequest
{
    /** Sources hold the imported rows, so asking for them (a partial reload) needs `persons.view_sources`. */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can(Permission::PersonsView->value)) {
            return false;
        }

        return ! $this->asksForSources() || $this->canViewSources();
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'history_page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'sources_page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ];
    }

    public function canViewSources(): bool
    {
        return $this->user()?->can(Permission::PersonsViewSources->value) ?? false;
    }

    /** The «فتح المراجعة» link leads to a screen that needs this permission. */
    public function canManageReviews(): bool
    {
        return $this->user()?->can(Permission::DataReviewManage->value) ?? false;
    }

    /** The roles tab offers add and delete only to who may update the person. */
    public function canManageRoles(): bool
    {
        return $this->user()?->can(Permission::PersonsUpdate->value) ?? false;
    }

    public function canViewCaseStudies(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesView->value) ?? false;
    }

    public function historyPage(): int
    {
        return $this->integer('history_page', 1);
    }

    public function sourcesPage(): int
    {
        return $this->integer('sources_page', 1);
    }

    private function asksForSources(): bool
    {
        $wanted = array_map('trim', explode(',', (string) $this->header('X-Inertia-Partial-Data')));

        return in_array('sources', $wanted, true);
    }
}
