<?php

namespace App\Http\Requests\ExternalCases;

use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Services\ExternalCases\ExternalCaseFieldRules;
use App\Services\ExternalCases\NewExternalCase;
use App\Support\GovernorateAccess;
use App\Support\NationalId;
use App\Support\PhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

class StoreExternalCaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ExternalCase::class) ?? false;
    }

    /** A user restricted to one governorate does not choose it: an empty choice becomes their own. */
    protected function prepareForValidation(): void
    {
        $user = $this->user();

        if ($user !== null && ! GovernorateAccess::seesAll($user, Permission::ExternalCasesAllGovernorates) && blank($this->input('person.governorate_id'))) {
            $this->merge(['person' => [...(array) $this->input('person', []), 'governorate_id' => $user->governorate_id]]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'national_id' => ['required', 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail): void {
                NationalId::inspect($value)->normalized !== null || $fail(__('external_cases.errors.id_unusable'));
            }],
            ...ExternalCaseFieldRules::personRules(),
            ...ExternalCaseFieldRules::caseRules(),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ExternalCaseFieldRules::attributes();
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $phone = $this->input('person.phone');

            filled($phone) && PhoneNormalizer::normalize($phone) === null
                && $validator->errors()->add('person.phone', __('external_cases.errors.phone_invalid'));
        }];
    }

    public function toNewExternalCase(): NewExternalCase
    {
        $valid = $this->validated();
        $id = NationalId::inspect($valid['national_id']);
        $person = Arr::only($valid['person'], ExternalCaseFieldRules::PERSON_FIELDS);
        $person['phone'] = filled($person['phone'] ?? null) ? PhoneNormalizer::normalize($person['phone']) : null;

        return new NewExternalCase((string) $id->normalized, $id->status, $person, Arr::only($valid, array_keys(ExternalCaseFieldRules::caseRules())));
    }
}
