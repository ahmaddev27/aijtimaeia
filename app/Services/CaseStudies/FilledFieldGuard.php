<?php

namespace App\Services\CaseStudies;

use App\Models\Person;
use App\Support\ArabicNormalizer;
use App\Support\PhoneNormalizer;
use Illuminate\Validation\ValidationException;

/**
 * The rule of the first save button (FR-CS-05): a person field that already has a value cannot change, and a field
 * that was empty is filled from the form. The comparison runs here on the server; a locked field in the form is
 * only a convenience.
 */
class FilledFieldGuard
{
    /**
     * The submitted values of the person's fields, without the empty ones (an empty value never clears a field).
     *
     * @param  array<string, mixed>  $submitted
     * @return array<string, mixed>
     */
    public function submitted(array $submitted): array
    {
        $fields = array_intersect_key($submitted, array_flip(CaseStudyFieldRules::PERSON_FIELDS));

        return array_filter($fields, fn (mixed $value): bool => ! $this->isEmpty($value));
    }

    /**
     * @param  array<string, mixed>  $submitted
     * @return array<string, mixed> the fields to write: those the person has no value for
     *
     * @throws ValidationException when a field that has a value is submitted with a different one
     */
    public function blanksToFill(Person $person, array $submitted): array
    {
        $blanks = [];
        $locked = [];

        foreach ($this->submitted($submitted) as $field => $value) {
            $stored = $this->stored($person, $field);

            if ($this->isEmpty($stored)) {
                $blanks[$field] = $value;
            } elseif (! $this->same($field, $stored, $value)) {
                $locked["person.{$field}"] = (string) __('case_study_create.errors.field_locked');
            }
        }

        if ($locked !== []) {
            throw ValidationException::withMessages($locked);
        }

        return $blanks;
    }

    private function stored(Person $person, string $field): mixed
    {
        $value = $person->getAttributes()[$field] ?? null;

        return $field === 'birth_date' && $value !== null ? substr((string) $value, 0, 10) : $value;
    }

    private function same(string $field, mixed $stored, mixed $submitted): bool
    {
        return match ($field) {
            'full_name' => ArabicNormalizer::forDisplay($stored) === ArabicNormalizer::forDisplay($submitted),
            'phone_primary' => (PhoneNormalizer::normalize($submitted) ?? (string) $submitted) === (string) $stored,
            default => trim((string) $stored) === trim((string) $submitted),
        };
    }

    private function isEmpty(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }
}
