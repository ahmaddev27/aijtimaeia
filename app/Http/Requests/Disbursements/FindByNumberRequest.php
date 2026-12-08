<?php

namespace App\Http\Requests\Disbursements;

use App\Enums\DisbursementSearchKind;
use App\Enums\DisbursementSection;
use App\Services\Search\DisbursementSearchClassifier;
use App\Services\Search\DisbursementSearchQuery;
use App\Support\OutgoingNumberInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The approval-screen box, plus the section it searches. The structure takes an outgoing number, a national ID or a
 * name and a page of a result list; the humanitarian cases take their own outgoing number only.
 */
class FindByNumberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // the route permission middleware decides
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'section' => ['nullable', Rule::enum(DisbursementSection::class)],
            'number' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->section() === DisbursementSection::External) {
                $this->externalNumberError($validator);

                return;
            }

            $search = $this->search();

            if ($search->kind === DisbursementSearchKind::Invalid) {
                $validator->errors()->add('number', __('disbursements.validation.'.$search->errorKey));
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['number' => __('disbursements.attributes.number')];
    }

    public function section(): DisbursementSection
    {
        return DisbursementSection::tryFrom((string) $this->input('section')) ?? DisbursementSection::Structure;
    }

    private function externalNumberError(Validator $validator): void
    {
        $typed = trim((string) $this->input('number'));

        if ($typed !== '' && OutgoingNumberInput::parse($typed) === null) {
            $validator->errors()->add('number', __('disbursements.validation.external_number'));
        }
    }

    public function search(): DisbursementSearchQuery
    {
        return app(DisbursementSearchClassifier::class)->classify($this->input('number'));
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?: 1);
    }
}
