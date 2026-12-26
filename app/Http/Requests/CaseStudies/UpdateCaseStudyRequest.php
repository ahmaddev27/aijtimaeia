<?php

namespace App\Http\Requests\CaseStudies;

use App\Enums\Currency;
use App\Enums\Permission;
use App\Http\Requests\Disbursements\Concerns\ReadsDisbursementInput;
use App\Models\CaseStudy;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Services\CaseStudies\DisbursementCorrection;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The edit of a pending or a disbursed study (FR-CS-09, FR-CS-11): the same study-field rules as the create form, and
 * nothing of the person. The payment of a disbursed study comes along only when it was corrected, and then all of it.
 */
class UpdateCaseStudyRequest extends FormRequest
{
    use ReadsDisbursementInput;

    private const NUMERIC_FIELDS = ['family_size', 'rent_amount', 'amount'];

    /** Any one of these makes the request a correction of the payment, with its own permission and rules. */
    private const MONEY_FIELDS = ['amount', 'currency', 'budget_fund_id', 'budget_governorate_id', 'disbursed_on', 'disbursement_seen'];

    private ?CaseStudy $study = null;

    /** The study is read first, so one that is gone answers 404 and not a 403 about its money. */
    public function authorize(): bool
    {
        $this->study();
        $user = $this->user();

        return $user !== null
            && $user->can(Permission::CaseStudiesUpdate->value)
            && (! $this->correctsDisbursement() || $user->can('editDisbursement', CaseStudy::class));
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            ...CaseStudyFieldRules::studyRules(detailsRequired: false),
            ...CaseStudyFieldRules::senderRules($this->study()->sender_committee_id),
            ...($this->correctsDisbursement() ? $this->moneyRules() : []),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            ...CaseStudyFieldRules::senderMessages(),
            ...CaseStudyFieldRules::budgetLineMessages(),
            ...CaseStudyFieldRules::disbursedOnMessages(),
            // A missing or broken digest says the same as a wrong one: the page does not show the payment as it is.
            'disbursement_seen' => (string) __('case_studies.errors.disbursement_changed'),
        ];
    }

    /** @return array<string, mixed> the study's own fields, without the payment */
    public function fields(): array
    {
        return array_diff_key($this->validated(), array_flip(self::MONEY_FIELDS));
    }

    /** The corrected payment, or null when only the study's own data is saved. */
    public function correction(): ?DisbursementCorrection
    {
        if (! $this->correctsDisbursement()) {
            return null;
        }

        return new DisbursementCorrection(
            amount: $this->amount(),
            currency: Currency::from($this->currency()),
            fundId: $this->budgetFundId(),
            governorateId: $this->budgetGovernorateId(),
            day: (string) $this->validated('disbursed_on'),
            seen: (string) $this->validated('disbursement_seen'),
        );
    }

    /** Numbers typed with Arabic-Indic digits are accepted (FR-CS-01). */
    protected function prepareForValidation(): void
    {
        $merge = [];
        foreach (self::NUMERIC_FIELDS as $field) {
            is_string($this->input($field)) && $merge[$field] = CaseStudyFieldRules::plainNumber($this->input($field));
        }

        $this->merge($merge);
    }

    private function correctsDisbursement(): bool
    {
        return $this->hasAny(self::MONEY_FIELDS);
    }

    /**
     * Both «البند» fields must be there, empty or not: one that was left out would charge the study's own governorate
     * without anyone choosing it.
     *
     * @return array<string, array<int, mixed>>
     */
    private function moneyRules(): array
    {
        $line = CaseStudyFieldRules::budgetLineRules($this->study()->budget_fund_id, $this->study()->budget_governorate_id);

        return [
            ...CaseStudyFieldRules::amountRules(),
            ...array_map(fn (array $rules): array => ['present', ...$rules], $line),
            'disbursed_on' => CaseStudyFieldRules::disbursedOnRules(),
            'disbursement_seen' => ['required', 'string', 'size:64'],
        ];
    }

    /** What the rules need of the study: the committee and the line it has now stay valid even after they were switched off. */
    private function study(): CaseStudy
    {
        return $this->study ??= CaseStudy::query()
            ->whereKey($this->route('caseStudy'))
            ->firstOrFail(['id', 'sender_committee_id', 'budget_fund_id', 'budget_governorate_id']);
    }
}
