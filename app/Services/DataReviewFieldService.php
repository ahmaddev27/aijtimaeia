<?php

namespace App\Services;

use App\Models\Person;
use App\Repositories\Contracts\PersonRepository;
use App\Support\ArabicNormalizer;
use Illuminate\Validation\ValidationException;

/**
 * Turns the field a review item is about, plus a value, into the person columns PersonService can write.
 * Lookup values arrive as names (that is how the import records them), so they are matched on the normalised name.
 */
class DataReviewFieldService
{
    private const DIRECT = ['full_name' => 'full_name', 'national_id' => 'national_id', 'phone_primary' => 'phone_primary', 'gender' => 'gender'];

    private const LOOKUPS = ['governorate' => 'governorate_id', 'sector' => 'sector_id', 'region' => 'region_id'];

    public function __construct(private readonly PersonRepository $persons) {}

    public function isApplicable(?string $field): bool
    {
        return $field !== null && (isset(self::DIRECT[$field]) || isset(self::LOOKUPS[$field]));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException when the field cannot take a value or a lookup name does not resolve to one row
     */
    public function attributes(Person $person, ?string $field, string $value): array
    {
        if (isset(self::DIRECT[(string) $field])) {
            return [self::DIRECT[$field] => $value];
        }

        if (! isset(self::LOOKUPS[(string) $field])) {
            throw ValidationException::withMessages(['resolution' => __('data_reviews.errors.field_not_applicable')]);
        }

        $id = $this->lookupId($person, (string) $field, ArabicNormalizer::forSearch($value));

        return $id === null
            ? throw ValidationException::withMessages(['value' => __('data_reviews.errors.lookup_not_found')])
            : [self::LOOKUPS[$field] => $id];
    }

    private function lookupId(Person $person, string $field, string $normalizedName): ?int
    {
        return match ($field) {
            'governorate' => $this->persons->governorateIdByName($normalizedName),
            'sector' => $this->persons->sectorIdByName($normalizedName, $person->governorate_id),
            default => $this->persons->regionIdByName($normalizedName, $person->sector_id),
        };
    }
}
