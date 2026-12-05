<?php

namespace App\Http\Requests\Persons;

use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Models\Governorate;
use App\Models\OrgTask;
use App\Models\Region;
use App\Models\Sector;
use App\Support\BusinessTime;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The fields shared by adding and editing a person. Format checks live here; the rules that need the
 * database state of the person (duplicate id, hierarchy) are enforced by PersonService.
 */
abstract class PersonWriteRequest extends FormRequest
{
    private const INTEGER_FIELDS = ['governorate_id', 'sector_id', 'region_id', 'org_task_id'];

    /** @return array<string, array<int, mixed>> */
    protected function fieldRules(): array
    {
        return [
            'full_name' => ['string', 'max:190'],
            'national_id' => ['nullable', 'string', 'max:20'],
            'gender' => ['nullable', Rule::enum(Gender::class)],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.BusinessTime::today()->toDateString(), 'after:1900-01-01'],
            'marital_status' => ['nullable', Rule::enum(MaritalStatus::class)],
            'address' => ['nullable', 'string', 'max:255'],
            'phone_primary' => ['nullable', 'string', 'max:20'],
            'phone_secondary' => ['nullable', 'string', 'max:20'],
            'governorate_id' => ['nullable', 'integer', Rule::exists(Governorate::class, 'id')],
            'sector_id' => ['nullable', 'integer', Rule::exists(Sector::class, 'id')],
            'region_id' => ['nullable', 'integer', Rule::exists(Region::class, 'id')],
            'org_task_id' => ['nullable', 'integer', Rule::exists(OrgTask::class, 'id')],
            'is_verified' => ['boolean'],
            'is_leadership' => ['boolean'],
            'in_allowance_list' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return array_map(
            fn (string $name): string => (string) __("persons.attributes.{$name}"),
            array_combine(array_keys($this->fieldRules()), array_keys($this->fieldRules())),
        );
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'exists' => __('persons.edit.lookup_missing'),
            'birth_date.date_format' => __('persons.edit.birth_date_format'),
            'birth_date.before_or_equal' => __('persons.edit.birth_date_future'),
        ];
    }

    /**
     * The validated fields as the service expects them: blank text becomes null, ids become integers.
     *
     * @return array<string, mixed>
     */
    public function personAttributes(): array
    {
        $values = $this->validated();

        foreach ($values as $field => $value) {
            $values[$field] = match (true) {
                is_string($value) && trim($value) === '' => null,
                in_array($field, self::INTEGER_FIELDS, true) && $value !== null => (int) $value,
                default => $value,
            };
        }

        return $values;
    }
}
