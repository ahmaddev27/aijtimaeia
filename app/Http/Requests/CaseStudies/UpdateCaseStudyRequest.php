<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Permission;
use App\Models\CaseStudy;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;

/** The edit of a pending study (FR-CS-09): the same study-field rules as the create form, and nothing of the person. */
class UpdateCaseStudyRequest extends FormRequest
{
    private const NUMERIC_FIELDS = ['family_size', 'rent_amount'];

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CaseStudiesUpdate->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [...CaseStudyFieldRules::studyRules(detailsRequired: false), ...CaseStudyFieldRules::senderRules($this->currentCommitteeId())];
    }

    /** The committee the study has now: it stays valid on an edit even after the committee was deactivated. */
    private function currentCommitteeId(): ?int
    {
        $id = CaseStudy::query()->whereKey($this->route('caseStudy'))->value('sender_committee_id');

        return $id === null ? null : (int) $id;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return CaseStudyFieldRules::senderMessages();
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return CaseStudyFieldRules::attributes();
    }

    /** @return array<string, mixed> */
    public function fields(): array
    {
        return $this->validated();
    }

    /** Numbers typed with Arabic-Indic digits are accepted (FR-CS-01). */
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (self::NUMERIC_FIELDS as $field) {
            is_string($this->input($field)) && $merge[$field] = str_replace(['٫', '٬', ','], ['.', '', ''], NumericText::prepare(trim($this->input($field))));
        }

        $this->merge($merge);
    }
}
