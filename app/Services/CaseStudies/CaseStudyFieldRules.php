<?php

namespace App\Services\CaseStudies;

use App\Enums\CaseStudySenderType;
use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Models\Committee;
use App\Support\BusinessTime;
use App\Support\NumericText;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * The validation of the fields of a case study (FR-CS-04), kept in one place so the create and the edit requests
 * enforce the same list. The person's own fields have their rules here too, under the `person.` prefix.
 */
final class CaseStudyFieldRules
{
    public const MAX_AMOUNT = '9999999999.99';

    /** The columns of the person the form can fill or change. */
    public const PERSON_FIELDS = [
        'full_name', 'gender', 'birth_date', 'marital_status', 'address', 'phone_primary',
        'governorate_id', 'sector_id', 'region_id', 'org_task_id',
    ];

    /**
     * @param  bool  $detailsRequired  false on an update: a study that came from the Excel import has no family size, housing or description, and the editor must not invent them
     * @return array<string, array<int, mixed>>
     */
    public static function studyRules(bool $detailsRequired = true): array
    {
        $need = $detailsRequired ? 'required' : 'nullable';
        $rented = HousingType::Rented->value;

        return [
            'task_title' => ['nullable', 'string', 'max:255'],
            'family_size' => [$need, 'integer', 'between:1,99'],
            'housing_type' => [$need, Rule::enum(HousingType::class)],
            'housing_condition' => ['nullable', 'string', 'max:255'],
            'rent_amount' => ["required_if:housing_type,{$rented}", "prohibited_unless:housing_type,{$rented}", 'nullable', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.self::MAX_AMOUNT],
            'rent_currency' => ["required_if:housing_type,{$rented}", "prohibited_unless:housing_type,{$rented}", 'nullable', Rule::enum(Currency::class)],
            'case_description' => [$need, 'string', 'max:5000'],
        ];
    }

    /**
     * The sending party (issue #246), asked by the staff create and edit forms only. It is kept out of studyRules()
     * on purpose: the public intake form and the external cases share that list and do not collect a sender.
     *
     * @param  int|null  $keepCommitteeId  an edit also accepts the committee the study already has, even if it was deactivated since
     * @return array<string, array<int, mixed>>
     */
    public static function senderRules(?int $keepCommitteeId = null): array
    {
        $committee = CaseStudySenderType::Committee->value;
        $other = CaseStudySenderType::Other->value;

        return [
            'sender_type' => ['required', Rule::enum(CaseStudySenderType::class)],
            'sender_committee_id' => ["required_if:sender_type,{$committee}", 'nullable', 'integer', self::activeOr(Committee::class, $keepCommitteeId)],
            'sender_name' => ["required_if:sender_type,{$other}", 'nullable', 'string', 'max:150', 'not_regex:/[<>\p{Cc}]/u'],
        ];
    }

    /** @return array<string, string> */
    public static function senderMessages(): array
    {
        return [
            'sender_committee_id.exists' => (string) __('case_study_create.errors.sender_committee_missing'),
            'sender_committee_id.required_if' => (string) __('case_study_create.errors.sender_committee_required'),
            'sender_name.not_regex' => (string) __('case_study_create.errors.sender_name_invalid'),
            'sender_name.required_if' => (string) __('case_study_create.errors.sender_name_required'),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function disbursementRules(): array
    {
        return [...self::amountRules(), ...self::budgetLineRules()];
    }

    /**
     * An amount and its currency: the disbursement's and the governorate's proposed amount follow the same limits.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function amountRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.self::MAX_AMOUNT],
            'currency' => ['required', Rule::enum(Currency::class)],
        ];
    }

    /**
     * The «البند» the disbursement is charged to: an active fund, an active governorate, or neither for the record's own
     * governorate (#276, #359). A fund and a governorate together are refused.
     *
     * @param  int|null  $keepFundId  a correction also accepts the fund the study is already charged to, even if it was switched off since
     * @param  int|null  $keepGovernorateId  the same for a governorate
     * @return array<string, array<int, mixed>>
     */
    public static function budgetLineRules(?int $keepFundId = null, ?int $keepGovernorateId = null): array
    {
        return [
            'budget_fund_id' => ['nullable', 'integer', self::activeOr('budget_funds', $keepFundId)],
            'budget_governorate_id' => ['nullable', 'integer', self::activeOr('governorates', $keepGovernorateId), 'prohibits:budget_fund_id'],
        ];
    }

    /**
     * An active row, or the one the record already points to. The «or» is grouped, so it never escapes the rule's own id condition.
     *
     * @param  string  $table  a table name or a model class
     */
    private static function activeOr(string $table, ?int $keepId): Exists
    {
        return Rule::exists($table, 'id')->where(fn ($group) => $group->where(fn ($either) => $either->where('is_active', true)->when($keepId, fn ($q) => $q->orWhere('id', $keepId))));
    }

    /**
     * The day a payment was made, picked without an hour: not in the future of the business zone.
     *
     * @return array<int, mixed>
     */
    public static function disbursedOnRules(): array
    {
        return ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.BusinessTime::today()->toDateString()];
    }

    /**
     * The day of a new study, today when none is sent: not in the future of the business zone.
     *
     * @return array<int, mixed>
     */
    public static function studyDateRules(): array
    {
        return ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.BusinessTime::today()->toDateString()];
    }

    /** @return array<string, string> */
    public static function studyDateMessages(): array
    {
        return [
            'study_date.date_format' => (string) __('case_study_create.errors.study_date_invalid'),
            'study_date.after' => (string) __('case_study_create.errors.study_date_invalid'),
            'study_date.before_or_equal' => (string) __('case_study_create.errors.study_date_future'),
        ];
    }

    /** @return array<string, string> */
    public static function disbursedOnMessages(): array
    {
        return [
            'disbursed_on.required' => (string) __('case_study_import.errors.date_required'),
            'disbursed_on.date_format' => (string) __('case_study_import.errors.date_invalid'),
            'disbursed_on.after' => (string) __('case_study_import.errors.date_invalid'),
            'disbursed_on.before_or_equal' => (string) __('case_study_import.errors.date_future'),
        ];
    }

    /** @return array<string, string> */
    public static function budgetLineMessages(): array
    {
        return [
            'budget_governorate_id.exists' => (string) __('budgets.line_errors.governorate_inactive'),
            'budget_governorate_id.prohibits' => (string) __('budgets.line_errors.both'),
        ];
    }

    /** @return array<string, array<int, mixed>> the person's fields under the `person.` prefix of the staff forms */
    public static function personRules(): array
    {
        $rules = ['person' => ['required', 'array']];

        foreach (self::personFieldRules() as $field => $fieldRules) {
            $rules["person.{$field}"] = $fieldRules;
        }

        return $rules;
    }

    /** @return array<string, array<int, mixed>> the same rules by plain field name, for forms that post them flat */
    public static function personFieldRules(): array
    {
        return [
            'full_name' => ['nullable', 'string', 'max:190'],
            'national_id' => ['nullable', 'string', 'max:40'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.BusinessTime::today()->toDateString(), 'after:1900-01-01'],
            'marital_status' => ['required', Rule::enum(MaritalStatus::class)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone_primary' => ['nullable', 'string', 'max:30'],
            'governorate_id' => ['nullable', 'integer', 'exists:governorates,id'],
            'sector_id' => ['nullable', 'integer', 'exists:sectors,id'],
            'region_id' => ['nullable', 'integer', 'exists:regions,id'],
            'org_task_id' => ['nullable', 'integer', 'exists:org_tasks,id'],
        ];
    }

    /** Digits typed in Arabic-Indic form, and the thousands and decimal marks of Arabic keyboards, become plain numbers (FR-CS-01). */
    public static function plainNumber(string $value): string
    {
        return str_replace(['٫', '٬', ','], ['.', '', ''], NumericText::prepare(trim($value)));
    }

    /** @return array<string, string> the Arabic field names of both lists */
    public static function attributes(): array
    {
        return (array) __('case_study_create.attributes') + ['budget_fund_id' => 'البند', 'budget_governorate_id' => 'البند', 'disbursed_on' => 'تاريخ الصرف', 'study_date' => 'تاريخ الدراسة'];
    }
}
