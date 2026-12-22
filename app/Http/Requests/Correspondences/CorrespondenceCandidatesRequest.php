<?php

namespace App\Http\Requests\Correspondences;

use App\Enums\Currency;
use App\Enums\Permission;
use App\Support\NumericText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The «مراسلة جماعية جديدة» screen: a currency (and a governorate to narrow the list, never a lock), then a page of the eligible studies and a search. */
class CorrespondenceCandidatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesCreate->value) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('page'))) {
            $this->merge(['page' => NumericText::sanitize($this->input('page'))]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'governorate_id' => ['nullable', 'integer', Rule::exists('governorates', 'id')],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('correspondences.attributes');
    }

    public function governorateId(): ?int
    {
        $id = $this->validated('governorate_id');

        return $id === null ? null : (int) $id;
    }

    public function currency(): ?Currency
    {
        $currency = $this->validated('currency');

        return $currency === null ? null : Currency::from((string) $currency);
    }

    public function search(): ?string
    {
        $search = $this->validated('q');

        return is_string($search) && trim($search) !== '' ? trim($search) : null;
    }
}
