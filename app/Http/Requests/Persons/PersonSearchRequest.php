<?php

namespace App\Http\Requests\Persons;

use App\Enums\CaseStudyStatus;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\Permission;
use App\Enums\PersonSource;
use App\Enums\SearchType;
use App\Services\Search\PersonSearchCriteria;
use App\Services\Search\PersonSearchFilters;
use App\Services\Search\SearchQuery;
use App\Services\Search\SearchQueryClassifier;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PersonSearchRequest extends FormRequest
{
    private const BOOLEAN_KEYS = ['is_leadership', 'in_allowance_list', 'is_verified', 'has_open_review'];

    private ?SearchQuery $classified = null;

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::PersonsView->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        // The frontend sends booleans as "true"/"false" in the query string, which the `boolean` rule rejects.
        $normalised = [];

        foreach (self::BOOLEAN_KEYS as $key) {
            $value = $this->input($key);

            if (is_string($value) && in_array(strtolower($value), ['true', 'false'], true)) {
                $normalised[$key] = strtolower($value) === 'true' ? '1' : '0';
            }
        }

        $this->merge($normalised);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'sector_id' => ['nullable', 'integer', 'min:1'],
            'region_id' => ['nullable', 'integer', 'min:1'],
            'org_task_id' => ['nullable', 'integer', 'min:1'],
            'committee_id' => ['nullable', 'integer', 'min:1'],
            'is_leadership' => ['nullable', 'boolean'],
            'in_allowance_list' => ['nullable', 'boolean'],
            'id_status' => ['nullable', Rule::enum(IdStatus::class)],
            'is_verified' => ['nullable', 'boolean'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'source' => ['nullable', Rule::enum(PersonSource::class)],
            'case_study_status' => ['nullable', Rule::enum(CaseStudyStatus::class)],
            'has_open_review' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(PersonSearchCriteria::SORTS)],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'per_page' => ['nullable', 'integer', Rule::in(PersonSearchCriteria::PER_PAGE_OPTIONS)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return array_map(fn (string $name): string => (string) __("persons.attributes.{$name}"), array_combine(
            array_keys($this->rules()),
            array_keys($this->rules()),
        ));
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->rejectUnusableQuery($validator);
            $this->rejectSecondaryFilterAlone($validator);
        }];
    }

    public function criteria(): PersonSearchCriteria
    {
        return new PersonSearchCriteria(
            $this->searchQuery(),
            $this->filters(),
            (string) $this->input('sort', PersonSearchCriteria::DEFAULT_SORT),
            (string) $this->input('dir', 'asc'),
            $this->integer('page', 1),
            $this->integer('per_page', PersonSearchCriteria::PER_PAGE_OPTIONS[0]),
        );
    }

    public function searchQuery(): SearchQuery
    {
        return $this->classified ??= app(SearchQueryClassifier::class)->classify($this->input('q'));
    }

    private function filters(): PersonSearchFilters
    {
        return new PersonSearchFilters(
            $this->filled('governorate_id') ? $this->integer('governorate_id') : null,
            $this->filled('sector_id') ? $this->integer('sector_id') : null,
            $this->filled('region_id') ? $this->integer('region_id') : null,
            $this->filled('org_task_id') ? $this->integer('org_task_id') : null,
            $this->filled('committee_id') ? $this->integer('committee_id') : null,
            $this->boolean('is_leadership'),
            $this->boolean('in_allowance_list'),
            $this->enum('id_status', IdStatus::class),
            $this->filled('is_verified') ? $this->boolean('is_verified') : null,
            $this->enum('gender', Gender::class),
            $this->enum('source', PersonSource::class),
            $this->canFilterByCaseStudy() ? $this->enum('case_study_status', CaseStudyStatus::class) : null,
            $this->boolean('has_open_review'),
        );
    }

    /** Without case_studies.view the filter is ignored (not refused), so it cannot reveal who has studies. */
    private function canFilterByCaseStudy(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesView->value) ?? false;
    }

    private function rejectUnusableQuery(Validator $validator): void
    {
        $type = $this->searchQuery()->type;

        if ($type->isRejected()) {
            $validator->errors()->add('q', __("persons.errors.{$type->value}"));
        }
    }

    private function rejectSecondaryFilterAlone(Validator $validator): void
    {
        $filters = $this->filters();
        $hasSearch = $this->searchQuery()->type !== SearchType::None;

        if ($filters->hasSecondaryFilter() && ! $hasSearch && ! $filters->hasIndexedFilter()) {
            $validator->errors()->add('filters', __('persons.errors.secondary_filter_alone'));
        }
    }
}
