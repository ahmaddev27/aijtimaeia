<?php

namespace App\Http\Requests\Correspondences;

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Enums\Permission;
use App\Services\Correspondences\CorrespondenceService;
use App\Services\Correspondences\NewCorrespondence;
use App\Support\OwnOriginReferer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The kind and the chosen study ids; the reason comes from the study's case description, not from the client. Which studies are really eligible is
 * decided by the service, under a lock; nothing else from the client (no amount) is read.
 */
class StoreCorrespondenceRequest extends FormRequest
{
    public const RETURN_BACK = 'back';

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesCreate->value) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(CorrespondenceKind::class)],
            'study_ids' => ['required', 'array', 'min:1', 'max:'.CorrespondenceService::MAX_STUDIES],
            'study_ids.*' => ['integer', 'min:1'],
            'governorate_id' => ['nullable', 'integer', 'min:1'],
            'currency' => ['nullable', Rule::enum(Currency::class)],
            // The list and the study page ask to land where they came from (with the print flash), not on the letters list.
            'return' => ['nullable', Rule::in([self::RETURN_BACK])],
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

    public function returnsToCaller(): bool
    {
        return $this->validated('return') === self::RETURN_BACK;
    }

    /** Where a `return=back` request lands: the same-origin Referer when it is the case-studies list or one study page. */
    public function callerUrl(string $fallback): string
    {
        return OwnOriginReferer::url($this, '#^/case-studies(/\d+)?$#', $fallback);
    }

    public function newCorrespondence(): NewCorrespondence
    {
        $data = $this->validated();

        return new NewCorrespondence(
            kind: CorrespondenceKind::from((string) $data['kind']),
            studyIds: array_values(array_map('intval', (array) $data['study_ids'])),
            governorateId: isset($data['governorate_id']) ? (int) $data['governorate_id'] : null,
            currency: isset($data['currency']) ? Currency::from((string) $data['currency']) : null,
        );
    }
}
