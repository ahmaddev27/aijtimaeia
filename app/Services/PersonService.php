<?php

namespace App\Services;

use App\Enums\AuditLogName;
use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Models\Person;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Persons\PersonDetailsService;
use App\Support\ArabicNormalizer;
use App\Support\NationalId;
use App\Support\PhoneNormalizer;
use Illuminate\Validation\ValidationException;

/**
 * Changes to an existing person. It runs inside the caller's transaction and never queues work:
 * the caller owns the commit, the data-version bump after it, and any audit entry that spans more than the person.
 */
class PersonService
{
    private const LOOKUP_COLUMNS = ['governorate_id', 'sector_id', 'region_id'];

    public function __construct(
        private readonly PersonRepository $persons,
        private readonly AuditLogger $audit,
        private readonly PersonDetailsService $detailsPage,
    ) {}

    /**
     * What the details page shows at once (M4-04); the deferred tabs are read through PersonDetailsService.
     *
     * @return array{person: array<string, mixed>, roles: list<array<string, mixed>>}|null null when the person does not exist
     */
    public function details(int $personId): ?array
    {
        return $this->detailsPage->details($personId);
    }

    /**
     * @param  array<string, mixed>  $attributes  column => new value, for the columns this service supports
     * @return Person the stored person; one audit entry holds the old and new value of each field that changed
     *
     * @throws ValidationException with the Arabic message under the offending column
     */
    public function update(Person $person, array $attributes): Person
    {
        $changes = [];
        foreach ($attributes as $column => $value) {
            $changes += $this->normalize($person, (string) $column, $value);
        }

        $this->assertHierarchy($person, $changes);

        $old = array_intersect_key($person->getAttributes(), $changes);
        $changes = array_filter($changes, fn (mixed $value, string $column): bool => (string) ($old[$column] ?? '') !== (string) $value, ARRAY_FILTER_USE_BOTH);

        $this->persons->update($person, $this->withDerived($changes));
        $this->audit->updated(AuditLogName::Person, $person, array_intersect_key($old, $changes), $changes);

        return $person;
    }

    /** @return array<string, mixed> */
    private function normalize(Person $person, string $column, mixed $value): array
    {
        return match (true) {
            $column === 'full_name' => $this->fullName($value),
            $column === 'national_id' => $this->nationalId($person, $value),
            $column === 'phone_primary', $column === 'phone_secondary' => [$column => $this->phone($column, $value)],
            $column === 'gender' => ['gender' => $this->gender($value)],
            in_array($column, self::LOOKUP_COLUMNS, true) => [$column => $this->lookupId($column, $value)],
            default => throw $this->invalid($column, 'unsupported_field'),
        };
    }

    /** @return array{full_name: string} */
    private function fullName(mixed $value): array
    {
        $name = ArabicNormalizer::forDisplay($value);

        return $name === '' ? throw $this->invalid('full_name', 'full_name_required') : ['full_name' => $name];
    }

    /** @return array{national_id: string, national_id_raw: string, id_status: string} */
    private function nationalId(Person $person, mixed $value): array
    {
        $result = NationalId::inspect($value);

        if ($result->status !== IdStatus::Valid || $result->normalized === null) {
            throw $this->invalid('national_id', 'national_id_invalid');
        }

        if ($this->persons->nationalIdTakenByOther($result->normalized, (int) $person->getKey())) {
            throw $this->invalid('national_id', 'national_id_taken');
        }

        return ['national_id' => $result->normalized, 'national_id_raw' => $result->normalized, 'id_status' => IdStatus::Valid->value];
    }

    private function phone(string $column, mixed $value): string
    {
        return PhoneNormalizer::normalize($value) ?? throw $this->invalid($column, 'phone_invalid');
    }

    private function gender(mixed $value): string
    {
        $gender = is_string($value) ? Gender::tryFrom($value) : null;

        return $gender === null ? throw $this->invalid('gender', 'gender_invalid') : $gender->value;
    }

    private function lookupId(string $column, mixed $value): int
    {
        return is_int($value) && $value > 0 ? $value : throw $this->invalid($column, 'lookup_invalid');
    }

    /** @param  array<string, mixed>  $changes */
    private function assertHierarchy(Person $person, array $changes): void
    {
        if (array_intersect(self::LOOKUP_COLUMNS, array_keys($changes)) === []) {
            return;
        }

        $merged = $changes + $person->getAttributes();
        $consistent = $this->persons->hierarchyIsConsistent(
            $merged['governorate_id'] ?? null, $merged['sector_id'] ?? null, $merged['region_id'] ?? null,
        );

        $consistent || throw $this->invalid('governorate_id', 'hierarchy_mismatch');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function withDerived(array $changes): array
    {
        if ($changes === []) {
            return [];
        }

        isset($changes['full_name']) && $changes['search_name'] = ArabicNormalizer::forSearch($changes['full_name']);
        $changes['updated_by'] = auth()->id();

        return $changes;
    }

    private function invalid(string $column, string $message): ValidationException
    {
        return ValidationException::withMessages([$column => __('person_update.'.$message)]);
    }
}
