<?php

namespace App\Http\Requests\Governorate;

use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Services\Governorate\GovernorateLetterService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The requests chosen for a letter, the amount and currency proposed for each (#373) and an optional note; whether each
 * request is still available is the service's, under a lock. `proposals` runs in the order of `request_ids`, so an error
 * names the request by its place in the chosen list, like `request_ids.N`.
 */
class StoreGovernorateLetterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('member_requests.send_letter') === true;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'request_ids' => ['required', 'array', 'min:1', 'max:'.GovernorateLetterService::MAX_REQUESTS],
            'request_ids.*' => ['integer', 'min:1', 'distinct'],
            'note' => ['nullable', 'string', 'max:'.GovernorateLetterService::MAX_NOTE],
            ...$this->proposalRules(),
        ];
    }

    /** @return array<string, array<int, mixed>> the amount rules of the disbursement, once per chosen request */
    private function proposalRules(): array
    {
        $rules = [];

        foreach ($this->positions() as $index) {
            foreach (CaseStudyFieldRules::amountRules() as $field => $fieldRules) {
                $rules["proposals.{$index}.{$field}"] = $fieldRules;
            }
        }

        return $rules;
    }

    /** @return list<int> the places of the chosen requests, capped like the list itself */
    private function positions(): array
    {
        $count = min(count(array_values((array) $this->input('request_ids'))), GovernorateLetterService::MAX_REQUESTS);

        return $count > 0 ? range(0, $count - 1) : [];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = (array) __('governorate_letters.attributes');

        foreach ($this->positions() as $index) {
            foreach (['amount', 'currency'] as $field) {
                $attributes["proposals.{$index}.{$field}"] = __("governorate_letters.proposal.{$field}", ['position' => $index + 1]);
            }
        }

        return $attributes;
    }

    /** Numbers typed with Arabic-Indic digits are accepted, as in the disbursement (FR-CS-01). */
    protected function prepareForValidation(): void
    {
        $proposals = $this->input('proposals');

        if (! is_array($proposals)) {
            return;
        }

        foreach ($proposals as $index => $proposal) {
            is_array($proposal) && is_string($proposal['amount'] ?? null)
                && $proposals[$index]['amount'] = CaseStudyFieldRules::plainNumber($proposal['amount']);
        }

        $this->merge(['proposals' => $proposals]);
    }

    /** @return list<int> */
    public function requestIds(): array
    {
        return array_map('intval', array_values((array) $this->validated('request_ids')));
    }

    /** @return list<array{amount: string, currency: string}> in the order of requestIds(), the amount with two decimals */
    public function proposals(): array
    {
        $validated = (array) $this->validated('proposals');

        return array_map(fn (int $index): array => [
            'amount' => number_format((float) $validated[$index]['amount'], 2, '.', ''),
            'currency' => (string) $validated[$index]['currency'],
        ], array_keys($this->requestIds()));
    }

    public function note(): ?string
    {
        return $this->validated('note');
    }
}
