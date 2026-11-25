<?php

namespace App\Http\Requests\Disbursements;

use App\Enums\DisbursementSearchKind;
use App\Services\Search\DisbursementSearchClassifier;
use App\Services\Search\DisbursementSearchQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** The approval-screen box: an outgoing number, a national ID or a name, plus the page of a result list. */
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
            'number' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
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

    public function search(): DisbursementSearchQuery
    {
        return app(DisbursementSearchClassifier::class)->classify($this->input('number'));
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?: 1);
    }
}
