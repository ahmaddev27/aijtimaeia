<?php

namespace App\Http\Requests\Correspondences;

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\Permission;
use App\Services\Correspondences\CorrespondenceService;
use App\Services\Correspondences\NewCorrespondence;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The kind, the chosen study ids and, for an individual letter, the reason. Which studies are really eligible is
 * decided by the service, under a lock; nothing else from the client (no amount) is read.
 */
class StoreCorrespondenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesCreate->value) ?? false;
    }

    /** The reason is plain text on one line: tags are dropped and any run of whitespace becomes one space. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $plain = strip_tags($this->input('reason'));
            $this->merge(['reason' => trim((string) preg_replace('/\s+/u', ' ', $plain))]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(CorrespondenceKind::class)],
            'study_ids' => ['required', 'array', 'min:1', 'max:'.CorrespondenceService::MAX_STUDIES],
            'study_ids.*' => ['integer', 'min:1'],
            'reason' => ['nullable', 'string', 'max:'.CorrespondenceService::REASON_MAX],
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'study_ids.required' => __('correspondences.errors.none_selected'),
            'study_ids.min' => __('correspondences.errors.none_selected'),
            'study_ids.max' => __('correspondences.errors.too_many', ['max' => CorrespondenceService::MAX_STUDIES]),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return (array) __('correspondences.attributes');
    }

    public function newCorrespondence(): NewCorrespondence
    {
        $data = $this->validated();

        return new NewCorrespondence(
            kind: CorrespondenceKind::from((string) $data['kind']),
            studyIds: array_values(array_map('intval', (array) $data['study_ids'])),
            reason: $data['reason'] ?? null,
            governorateId: isset($data['governorate_id']) ? (int) $data['governorate_id'] : null,
            currency: isset($data['currency']) ? Currency::from((string) $data['currency']) : null,
        );
    }
}
