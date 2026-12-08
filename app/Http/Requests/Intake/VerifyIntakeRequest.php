<?php

namespace App\Http\Requests\Intake;

use App\Services\CaseStudies\CaseStudyFieldRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The two fields of the check. Nothing is validated here: a field that is missing, too long or of the wrong shape must
 * get the same answer as a wrong one, so the shape is judged by the verification itself. The values are only cut to
 * a fixed length, so what reaches the hash and the queries is bounded.
 */
class VerifyIntakeRequest extends FormRequest
{
    private const MAX_NATIONAL_ID = 40;

    private const MAX_CODE = 20;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }

    public function nationalId(): string
    {
        return mb_substr($this->text('national_id'), 0, self::MAX_NATIONAL_ID);
    }

    public function code(): string
    {
        return mb_substr($this->text('code'), 0, self::MAX_CODE);
    }

    private function text(string $field): string
    {
        $value = $this->input($field);

        return is_string($value) ? (string) preg_replace('/\s+/u', '', CaseStudyFieldRules::plainNumber($value)) : '';
    }
}
