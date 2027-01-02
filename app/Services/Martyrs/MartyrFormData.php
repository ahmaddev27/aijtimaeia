<?php

namespace App\Services\Martyrs;

use App\Enums\MaritalStatus;
use App\Enums\MartyrRank;
use App\Enums\MartyrRelativeKind;
use App\Models\Martyr;
use App\Models\MartyrRelative;
use BackedEnum;
use DateTimeInterface;

/**
 * The form of a martyr record in one normalised shape, used by the public submit, the staff forms, the stored update
 * (`martyr_updates.data`) and the comparison of a pending update with the record. Dates are `Y-m-d`, an empty value is
 * null, and the fields that depend on another one are emptied with it. The national id is not part of it.
 */
final readonly class MartyrFormData
{
    public const FIELDS = [
        'full_name', 'birth_date', 'martyrdom_date', 'gender', 'marital_status', 'is_employed', 'employer', 'job_title',
        'salary', 'salary_currency', 'governorate_id', 'rank', 'rank_other', 'org_area', 'agent_name', 'agent_relation',
        'agent_national_id', 'agent_phone', 'agent_phone_alt', 'housing_status', 'address', 'before_governorate_id',
        'before_area', 'family_governorate_id', 'family_area', 'info_source',
    ];

    public const SPOUSE_FIELDS = ['full_name', 'national_id', 'is_alive'];

    public const CHILD_FIELDS = ['full_name', 'gender', 'birth_date', 'health_status'];

    private const EMPLOYMENT_FIELDS = ['employer', 'job_title', 'salary', 'salary_currency'];

    /**
     * @param  array<string, mixed>  $fields  every name of FIELDS, by column name
     * @param  list<array<string, mixed>>  $spouses
     * @param  list<array<string, mixed>>  $children
     */
    private function __construct(public array $fields, public array $spouses, public array $children) {}

    /** @param  array<string, mixed>  $input  validated input, or the stored data of an update */
    public static function fromArray(array $input): self
    {
        $fields = [];
        foreach (self::FIELDS as $field) {
            $fields[$field] = self::plain($input[$field] ?? null);
        }
        $fields = self::dependent(self::typed($fields));
        $single = $fields['marital_status'] === MaritalStatus::Single->value;

        return new self(
            $fields,
            $single ? [] : self::rows($input['spouses'] ?? null, self::SPOUSE_FIELDS),
            $single ? [] : self::rows($input['children'] ?? null, self::CHILD_FIELDS),
        );
    }

    public static function fromMartyr(Martyr $martyr): self
    {
        $input = [];
        foreach (self::FIELDS as $field) {
            $input[$field] = $martyr->getAttribute($field);
        }
        $input['spouses'] = $martyr->spouses->map(fn (MartyrRelative $row): array => $row->only(self::SPOUSE_FIELDS))->all();
        $input['children'] = $martyr->children->map(fn (MartyrRelative $row): array => $row->only(self::CHILD_FIELDS))->all();

        return self::fromArray($input);
    }

    /** @return array<string, mixed> the shape kept in `martyr_updates.data` */
    public function toArray(): array
    {
        return [...$this->fields, 'spouses' => $this->spouses, 'children' => $this->children];
    }

    /** @return list<array<string, mixed>> rows of `martyr_relatives`, without the martyr id */
    public function relativeRows(): array
    {
        return [
            ...self::numbered($this->spouses, MartyrRelativeKind::Spouse),
            ...self::numbered($this->children, MartyrRelativeKind::Child),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function numbered(array $rows, MartyrRelativeKind $kind): array
    {
        $blank = ['national_id' => null, 'gender' => null, 'birth_date' => null, 'health_status' => null, 'is_alive' => null];

        return array_map(
            fn (array $row, int $index): array => [...$blank, ...$row, 'kind' => $kind->value, 'position' => $index + 1],
            $rows,
            array_keys($rows),
        );
    }

    /**
     * @param  list<string>  $keys
     * @return list<array<string, mixed>>
     */
    private static function rows(mixed $rows, array $keys): array
    {
        $clean = [];
        foreach (is_array($rows) ? array_values($rows) : [] as $row) {
            $values = [];
            foreach ($keys as $key) {
                $values[$key] = self::plain($row[$key] ?? null);
            }
            $clean[] = array_key_exists('is_alive', $values) ? [...$values, 'is_alive' => self::boolean($values['is_alive'])] : $values;
        }

        return $clean;
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_string($value) => trim($value) === '' ? null : trim($value),
            default => $value,
        };
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function typed(array $fields): array
    {
        $fields['is_employed'] = self::boolean($fields['is_employed']);
        $fields['salary'] = $fields['salary'] === null ? null : number_format((float) $fields['salary'], 2, '.', '');
        foreach (['governorate_id', 'before_governorate_id', 'family_governorate_id'] as $key) {
            $fields[$key] = $fields[$key] === null ? null : (int) $fields[$key];
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function dependent(array $fields): array
    {
        if ($fields['is_employed'] !== true) {
            $fields = [...$fields, ...array_fill_keys(self::EMPLOYMENT_FIELDS, null)];
        }
        if ($fields['rank'] !== MartyrRank::Other->value) {
            $fields['rank_other'] = null;
        }

        return $fields;
    }

    private static function boolean(mixed $value): ?bool
    {
        return $value === null ? null : (bool) (int) $value;
    }
}
