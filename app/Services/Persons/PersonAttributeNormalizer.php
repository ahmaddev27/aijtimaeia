<?php

namespace App\Services\Persons;

use App\Enums\Gender;
use App\Enums\IdStatus;
use App\Enums\MaritalStatus;
use App\Exceptions\DeletedPersonExistsException;
use App\Models\Person;
use App\Repositories\Contracts\PersonRepository;
use App\Support\ArabicNormalizer;
use App\Support\NationalId;
use App\Support\PhoneNormalizer;
use DateTimeImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Turns the fields a caller sends into the columns that are stored, one arm per field, and rejects bad values
 * with an Arabic message under the offending field. `search_name` is not computed here: the model observer owns it.
 */
class PersonAttributeNormalizer
{
    public const LOOKUP_COLUMNS = ['governorate_id', 'sector_id', 'region_id'];

    private const FLAG_COLUMNS = ['is_verified', 'is_leadership', 'in_allowance_list'];

    private const ID_COLUMNS = [...self::LOOKUP_COLUMNS, 'org_task_id'];

    /** The size of the `full_name` column. */
    private const FULL_NAME_MAX = 190;

    private const EARLIEST_BIRTH_DATE = '1900-01-01';

    public function __construct(private readonly PersonRepository $persons) {}

    /**
     * @param  array<string, mixed>  $attributes  column => value
     * @param  Person|null  $person  the person being edited; null when adding one
     * @return array<string, mixed> column => stored value
     */
    public function normalize(array $attributes, ?Person $person = null): array
    {
        $changes = [];
        foreach ($attributes as $column => $value) {
            $changes += $this->column($person, (string) $column, $value);
        }

        return $changes;
    }

    /** @return array<string, mixed> */
    private function column(?Person $person, string $column, mixed $value): array
    {
        return match (true) {
            $column === 'full_name' => $this->fullName($value),
            $column === 'national_id' => $this->nationalId($person, $value),
            $column === 'phone_primary', $column === 'phone_secondary' => [$column => $this->phone($column, $value)],
            $column === 'gender' => ['gender' => $this->gender($value)],
            $column === 'marital_status' => ['marital_status' => $this->maritalStatus($value)],
            $column === 'birth_date' => ['birth_date' => $this->birthDate($value)],
            $column === 'address' => ['address' => $this->address($value)],
            in_array($column, self::FLAG_COLUMNS, true) => [$column => (int) filter_var($value, FILTER_VALIDATE_BOOLEAN)],
            in_array($column, self::ID_COLUMNS, true) => [$column => $this->lookupId($column, $value)],
            default => throw $this->invalid($column, 'unsupported_field'),
        };
    }

    /** @return array{full_name: string} */
    private function fullName(mixed $value): array
    {
        $name = ArabicNormalizer::forDisplay($value);

        return match (true) {
            $name === '' => throw $this->invalid('full_name', 'full_name_required'),
            mb_strlen($name) > self::FULL_NAME_MAX => throw $this->invalid('full_name', 'full_name_too_long'),
            default => ['full_name' => $name],
        };
    }

    /**
     * A blank id leaves the stored one alone: an id can be corrected but not removed.
     *
     * @return array{national_id?: string, national_id_raw?: string, id_status?: string}
     */
    private function nationalId(?Person $person, mixed $value): array
    {
        if ($this->isBlank($value)) {
            return [];
        }

        $result = NationalId::inspect($value);

        if ($result->status !== IdStatus::Valid || $result->normalized === null) {
            throw $this->invalid('national_id', 'national_id_invalid');
        }

        $this->assertNationalIdFree($result->normalized, $person);

        return ['national_id' => $result->normalized, 'national_id_raw' => $result->normalized, 'id_status' => IdStatus::Valid->value];
    }

    private function assertNationalIdFree(string $nationalId, ?Person $person): void
    {
        $holder = $this->persons->findByNationalId($nationalId);

        if ($holder === null || $holder->getKey() === $person?->getKey()) {
            return;
        }

        throw $person === null && $holder->trashed()
            ? DeletedPersonExistsException::for((int) $holder->getKey())
            : $this->invalid('national_id', 'national_id_taken');
    }

    private function phone(string $column, mixed $value): ?string
    {
        return $this->isBlank($value) ? null : (PhoneNormalizer::normalize($value) ?? throw $this->invalid($column, 'phone_invalid'));
    }

    private function gender(mixed $value): ?string
    {
        return $this->isBlank($value) ? null : $this->enumValue(Gender::class, 'gender', $value);
    }

    private function maritalStatus(mixed $value): ?string
    {
        return $this->isBlank($value) ? null : $this->enumValue(MaritalStatus::class, 'marital_status', $value);
    }

    /** @param  class-string<Gender|MaritalStatus>  $enum */
    private function enumValue(string $enum, string $column, mixed $value): string
    {
        $case = is_string($value) ? $enum::tryFrom($value) : null;

        return $case === null ? throw $this->invalid($column, $column.'_invalid') : $case->value;
    }

    private function birthDate(mixed $value): ?string
    {
        if ($this->isBlank($value)) {
            return null;
        }

        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
        $valid = $date !== false && $date->format('Y-m-d') === $value
            && $value > self::EARLIEST_BIRTH_DATE && $date <= new DateTimeImmutable('today');

        return $valid ? $value : throw $this->invalid('birth_date', 'birth_date_invalid');
    }

    private function address(mixed $value): ?string
    {
        $address = ArabicNormalizer::forDisplay($value);

        return match (true) {
            $address === '' => null,
            mb_strlen($address) > 255 => throw $this->invalid('address', 'address_too_long'),
            default => $address,
        };
    }

    private function lookupId(string $column, mixed $value): ?int
    {
        return match (true) {
            $value === null || $value === '' => null,
            is_int($value) && $value > 0 => $value,
            default => throw $this->invalid($column, 'lookup_invalid'),
        };
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    private function invalid(string $column, string $message): ValidationException
    {
        return ValidationException::withMessages([$column => __('person_update.'.$message)]);
    }
}
