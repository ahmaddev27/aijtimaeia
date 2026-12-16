<?php

namespace App\Http\Requests\Persons;

use App\Enums\Permission;
use App\Enums\SearchType;
use App\Services\Search\SearchQueryClassifier;
use Illuminate\Contracts\Validation\Validator;

/** The search page's own criteria (so the file matches the screen), for a user who may export. */
class PersonExportRequest extends PersonSearchRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PersonsExport->value) ?? false;
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->refuseUnusableSearch($validator);

                if ($validator->errors()->isEmpty() && $this->criteria()->isEmpty()) {
                    $validator->errors()->add('q', __('export.errors.nothing_to_export'));
                }
            },
        ];
    }

    /** The page only hints at a number that is too short; a file of it is refused. */
    public function queryError(): ?string
    {
        return $this->searchQuery()->type === SearchType::NumberTooShort
            ? __('persons.hints.number_too_short', ['min' => SearchQueryClassifier::ID_PREFIX_MIN_LENGTH])
            : parent::queryError();
    }

    private function refuseUnusableSearch(Validator $validator): void
    {
        foreach (['q' => $this->queryError(), 'filters' => $this->filterError()] as $key => $message) {
            if ($message !== null) {
                $validator->errors()->add($key, $message);
            }
        }
    }
}
