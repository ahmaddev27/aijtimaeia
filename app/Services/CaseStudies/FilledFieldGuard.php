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
     * A person moved to another governorate or sector cannot keep what stood under the old one. The form sends those
     * blank, and this is the only blank that is ever written.
     *
     * @param  array<string, mixed>  $submitted
     * @return array<string, null>
     */
    public function orphanedPlaces(Person $person, array $submitted): array
    {
        $children = match (true) {
            $this->replaced($person, $submitted, 'governorate_id') => ['sector_id', 'region_id'],
            $this->replaced($person, $submitted, 'sector_id') => ['region_id'],
            default => [],
        };
        $blank = array_filter(
            $children,
            fn (string $field): bool => array_key_exists($field, $submitted) && $this->isEmpty($submitted[$field]),
        );

        return array_fill_keys($blank, null);
    }

    /**
     * @param  array<string, mixed>  $submitted
     * @return array<string, mixed> the fields to write: those the person has no value for
     *
     * @throws ValidationException when a field that has a value is submitted with a different one
     */
    public function blanksToFill(Person $person, array $submitted): array
    {
        $compared = $this->compare($person, $submitted);

        if ($compared['differing'] !== []) {
            throw ValidationException::withMessages(array_fill_keys(
                array_map(fn (string $field): string => "person.{$field}", $compared['differing']),
                (string) __('case_study_create.errors.field_locked'),
            ));
        }

        return $compared['blanks'];
    }

    /**
     * The same comparison without the refusal, for the Excel import: a value that differs from the registry is only
     * reported and the registry value stays (issue #253).
     *
     * @param  array<string, mixed>  $submitted
     * @return array{blanks: array<string, mixed>, differing: list<string>} the fields to write, and the filled ones that disagree
     */
    public function compare(Person $person, array $submitted): array
    {
        $blanks = [];
        $differing = [];

        foreach ($this->submitted($submitted) as $field => $value) {
            $stored = $this->stored($person, $field);

            if ($this->isEmpty($stored)) {
                $blanks[$field] = $value;
            } elseif (! $this->same($field, $stored, $value)) {
                $differing[] = $field;
            }
        }

        return ['blanks' => $blanks, 'differing' => $differing];
    }

    /**
     * The file's values for the fields the registry holds with a different value: what «بيانات الملف» overwrites (#264).
     *
     * @param  array<string, mixed>  $submitted
     * @return array<string, mixed>
     */
    public function overwrites(Person $person, array $submitted): array
    {
        return array_intersect_key($this->submitted($submitted), array_flip($this->compare($person, $submitted)['differing']));
    }

    /** @param  array<string, mixed>  $submitted */
    private function replaced(Person $person, array $submitted, string $field): bool
    {
        $stored = $this->stored($person, $field);
        $value = $submitted[$field] ?? null;

        return ! $this->isEmpty($stored) && ! $this->isEmpty($value) && ! $this->same($field, $stored, $value);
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
