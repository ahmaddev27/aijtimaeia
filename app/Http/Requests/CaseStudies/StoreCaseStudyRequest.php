<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Permission;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Services\CaseStudies\CaseStudySenderService;
use App\Services\CaseStudies\NewCaseStudy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/** Both save buttons of the create form post this request (FR-CS-04 to FR-CS-06). */
class StoreCaseStudyRequest extends FormRequest
{
    private const NUMERIC_STUDY_FIELDS = ['family_size', 'rent_amount'];

    public function authorize(): bool
    {
        $user = $this->user();

        if ($user === null || ! $user->can(Permission::CaseStudiesCreate->value)) {
            return false;
        }

        // A person who is not in the registry yet is added in the same save, which needs persons.create too.
        return $this->filled('person_id') || $this->requiresExistingPerson() || $user->can(Permission::PersonsCreate->value);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $rules = [
            'person_id' => [$this->requiresExistingPerson() ? 'required' : 'nullable', 'integer', 'min:1', 'exists:persons,id'],
            ...CaseStudyFieldRules::personRules(),
            ...CaseStudyFieldRules::studyRules(),
            ...CaseStudyFieldRules::senderRules(),
            'study_date' => CaseStudyFieldRules::studyDateRules(),
        ];
        $rules['person.full_name'] = ['required_without:person_id', 'nullable', 'string', 'max:190'];

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return CaseStudyFieldRules::senderMessages() + CaseStudyFieldRules::studyDateMessages();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return CaseStudyFieldRules::attributes();
    }

    public function toNewCaseStudy(): NewCaseStudy
    {
        $data = $this->validated();

        return new NewCaseStudy(
            isset($data['person_id']) ? (int) $data['person_id'] : null,
            Arr::only($data['person'], [...CaseStudyFieldRules::PERSON_FIELDS, 'national_id']),
            Arr::only($data, [...array_keys(CaseStudyFieldRules::studyRules()), ...CaseStudySenderService::COLUMNS]),
            studyDate: $data['study_date'] ?? null,
        );
    }

    /** The button that updates the person's data works on a person who is already in the registry. */
    protected function requiresExistingPerson(): bool
    {
        return $this->routeIs('case-studies.store-with-update');
    }

    /** Numbers typed with Arabic-Indic digits are accepted (FR-CS-01). */
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (self::NUMERIC_STUDY_FIELDS as $field) {
            is_string($this->input($field)) && $merge[$field] = $this->digits($this->input($field));
        }

        $person = $this->input('person');
        if (is_array($person)) {
            foreach (['national_id', 'phone_primary'] as $field) {
                is_string($person[$field] ?? null) && $person[$field] = $this->digits($person[$field]);
            }
            $merge['person'] = $person;
        }

        $this->merge($merge);
    }

    private function digits(string $value): string
    {
        return CaseStudyFieldRules::plainNumber($value);
    }
}
