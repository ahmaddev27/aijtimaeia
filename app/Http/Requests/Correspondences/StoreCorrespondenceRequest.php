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
    public const RETURN_BACK = 'back';

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::CorrespondencesCreate->value) ?? false;
    }

    /** The reason is on one line: any run of whitespace, line breaks included, becomes one space. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim((string) preg_replace('/\s+/u', ' ', $this->input('reason')))]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(CorrespondenceKind::class)],
            'study_ids' => ['required', 'array', 'min:1', 'max:'.CorrespondenceService::MAX_STUDIES],
            'study_ids.*' => ['integer', 'min:1'],
            // Plain text: no angle brackets and no control characters (the letter escapes it anyway).
            'reason' => ['nullable', 'string', 'max:'.CorrespondenceService::REASON_MAX, 'regex:/^[^<>\p{C}]*$/u'],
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
            'reason.regex' => __('correspondences.errors.reason_invalid'),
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

    /**
     * Where a `return=back` request lands: the Referer only when it names this origin (scheme, host and port) and is
     * the case-studies list or one study page, never an address the client chose; otherwise the fallback. The URL is
     * rebuilt from the parsed parts, so nothing of the raw header is ever echoed back.
     */
    public function callerUrl(string $fallback): string
    {
        $parts = parse_url((string) $this->headers->get('referer'));

        if ($parts === false || ! $this->isOwnOrigin($parts) || preg_match('#^/case-studies(/\d+)?$#', $parts['path'] ?? '') !== 1) {
            return $fallback;
        }

        return $parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '').(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
    }

    /**
     * A bare path is internal; an absolute address must match this request's scheme, host (any letter case) and port.
     *
     * @param  array<string, int|string>  $parts
     */
    private function isOwnOrigin(array $parts): bool
    {
        if (! isset($parts['scheme']) && ! isset($parts['host'])) {
            return true;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        return $scheme === $this->getScheme()
            && strtolower((string) ($parts['host'] ?? '')) === strtolower($this->getHost())
            && (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)) === (int) $this->getPort();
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
