<?php

namespace App\Services\Martyrs;

use App\Enums\Gender;
use App\Enums\HealthStatus;
use App\Enums\HousingStatus;
use App\Enums\IdStatus;
use App\Enums\InfoSource;
use App\Enums\MaritalStatus;
use App\Enums\MartyrRank;
use App\Enums\SalaryCurrency;
use App\Models\Martyr;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Support\BusinessTime;
use App\Support\NationalId;
use Closure;
use Illuminate\Validation\Rule;

/**
 * The validation of a martyr form, shared by the public submit (everything needed) and the staff forms (only the name
 * is needed, so a partial record can be saved). The formats are the same for both.
 */
final class MartyrFieldRules
{
    private const MAX_SPOUSES = 4;

    private const MAX_CHILDREN = 25;

    /**
     * @param  array<string, mixed>  $input  the typed values, for the rules that compare two of them
     * @param  bool  $complete  true for the public form: its required fields must all be filled
     * @param  Martyr|null  $stored  the record being changed: an id it already holds is accepted as it is
     * @return array<string, array<int, mixed>>
     */
    public static function rules(array $input, bool $complete, ?Martyr $stored): array
    {
        $need = $complete ? 'required' : 'nullable';

        return [
            ...self::personal($input, $need),
            ...self::employment($need),
            ...self::organisation($need),
            ...self::agent($need, $stored),
            ...self::residence($need),
            ...self::relatives($need, $stored),
        ];
    }

    /**
     * Nine digits with a right check digit, unless the value is one the record already holds (the lists have typos the
     * family must not be stopped by).
     *
     * @param  list<string|null>  $stored
     */
    public static function nationalId(array $stored): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($stored): void {
            $typed = (string) $value;

            if (! in_array($typed, $stored, true) && NationalId::inspect($typed)->status !== IdStatus::Valid) {
                $fail((string) __('martyrs.errors.national_id'));
            }
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, array<int, mixed>>
     */
    private static function personal(array $input, string $need): array
    {
        $martyrdom = [$need, ...self::date()];
        filled($input['birth_date'] ?? null) && $martyrdom[] = 'after_or_equal:birth_date';

        return [
            'full_name' => ['required', 'string', 'max:150'],
            'birth_date' => [$need, ...self::date()],
            'martyrdom_date' => $martyrdom,
            'gender' => [$need, Rule::enum(Gender::class)],
            'marital_status' => [$need, Rule::enum(MaritalStatus::class)],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private static function employment(string $need): array
    {
        $only = 'exclude_unless:is_employed,1';

        return [
            'is_employed' => [$need, 'in:0,1'],
            'employer' => [$only, $need, 'string', 'max:150'],
            'job_title' => [$only, $need, 'string', 'max:150'],
            'salary' => [$only, $need, 'numeric', 'decimal:0,2', 'gt:0', 'max:'.CaseStudyFieldRules::MAX_AMOUNT],
            'salary_currency' => [$only, $need, Rule::enum(SalaryCurrency::class)],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private static function organisation(string $need): array
    {
        return [
            'governorate_id' => [$need, 'integer', 'exists:governorates,id'],
            'rank' => [$need, Rule::enum(MartyrRank::class)],
            'rank_other' => ['exclude_unless:rank,'.MartyrRank::Other->value, $need, 'string', 'max:150'],
            'org_area' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private static function agent(string $need, ?Martyr $stored): array
    {
        $phone = ['string', 'max:20', 'regex:/^[0-9+\- ]+$/D'];

        return [
            'agent_name' => [$need, 'string', 'max:150'],
            'agent_relation' => [$need, 'string', 'max:60'],
            'agent_national_id' => ['nullable', 'string', 'max:20', self::nationalId([$stored?->agent_national_id])],
            'agent_phone' => [$need, ...$phone],
            'agent_phone_alt' => ['nullable', ...$phone],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private static function residence(string $need): array
    {
        return [
            'housing_status' => [$need, Rule::enum(HousingStatus::class)],
            'address' => [$need, 'string', 'max:255'],
            'before_governorate_id' => [$need, 'integer', 'exists:governorates,id'],
            'before_area' => [$need, 'string', 'max:150'],
            'family_governorate_id' => [$need, 'integer', 'exists:governorates,id'],
            'family_area' => [$need, 'string', 'max:150'],
            'info_source' => [$need, Rule::enum(InfoSource::class)],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    private static function relatives(string $need, ?Martyr $stored): array
    {
        $single = 'exclude_if:marital_status,'.MaritalStatus::Single->value;
        $spouseIds = $stored === null ? [] : $stored->spouses->pluck('national_id')->all();

        return [
            'spouses' => [$single, 'nullable', 'array', 'max:'.self::MAX_SPOUSES],
            'spouses.*.full_name' => ['required', 'string', 'max:150'],
            'spouses.*.national_id' => ['nullable', 'string', 'max:20', self::nationalId($spouseIds)],
            'spouses.*.is_alive' => ['nullable', 'in:0,1'],
            'children' => [$single, 'nullable', 'array', 'max:'.self::MAX_CHILDREN],
            'children.*.full_name' => ['required', 'string', 'max:150'],
            'children.*.gender' => [$need, Rule::enum(Gender::class)],
            'children.*.birth_date' => [$need, ...self::date()],
            'children.*.health_status' => [$need, Rule::enum(HealthStatus::class)],
        ];
    }

    /** @return list<string> */
    private static function date(): array
    {
        return ['date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.BusinessTime::today()->toDateString()];
    }
}
