<?php

namespace App\Http\Requests\Martyrs;

use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Services\Martyrs\MartyrFormData;
use App\Support\NumericText;
use App\Support\PublicText;
use Illuminate\Foundation\Http\FormRequest;

/** The cleaning both martyr forms need before validation: untrusted text, and digits typed in the Arabic form. */
abstract class MartyrFormRequest extends FormRequest
{
    private const DIGIT_FIELDS = ['national_id', 'agent_national_id', 'agent_phone', 'agent_phone_alt'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = (array) __('martyrs.attributes');

        foreach ((array) __('martyrs.relative_attributes') as $list => $labels) {
            foreach ($labels as $field => $label) {
                $attributes["{$list}.*.{$field}"] = $label;
            }
        }

        return $attributes;
    }

    public function toData(): MartyrFormData
    {
        return MartyrFormData::fromArray($this->validated());
    }

    protected function prepareForValidation(): void
    {
        $input = $this->all();
        array_walk_recursive($input, function (mixed &$value, int|string $key): void {
            is_string($value) && $value = $this->cleaned((string) $key, $value);
        });

        $this->merge($input);
    }

    private function cleaned(string $field, string $value): string
    {
        $text = trim(PublicText::clean($value));

        return match (true) {
            $field === 'salary' => CaseStudyFieldRules::plainNumber($text),
            in_array($field, self::DIGIT_FIELDS, true) => NumericText::prepare($text),
            default => $text,
        };
    }
}
