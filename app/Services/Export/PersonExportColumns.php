<?php

namespace App\Services\Export;

use App\Models\Person;
use App\Services\Lookups\LookupMapCache;

/**
 * The columns the person export can carry. The keys are those of the results table, so the user's visible
 * columns pass straight through; unknown keys are dropped and the name column is always first.
 */
final class PersonExportColumns
{
    public const REQUIRED = 'full_name';

    public const DEFAULTS = ['full_name', 'national_id', 'phone_primary', 'governorate', 'sector', 'region'];

    /** Columns whose digits must stay text so a leading zero survives (national ID, phones). */
    private const TEXT = ['national_id', 'phone_primary', 'phone_secondary'];

    private const ORDER = [
        'full_name', 'national_id', 'id_status', 'gender', 'phone_primary', 'phone_secondary', 'governorate',
        'sector', 'region', 'org_task', 'is_verified', 'is_leadership', 'in_allowance_list', 'source',
    ];

    /**
     * @param  list<string>  $keys  in display order, already cleaned
     * @param  array<string, array<int, mixed>>  $maps  the lookup maps, read once: a cache read per cell would cost minutes
     */
    private function __construct(public readonly array $keys, private readonly array $maps) {}

    /** @param  mixed  $requested  any list of column keys, normally the user's saved visible columns */
    public static function for(mixed $requested, LookupMapCache $lookups): self
    {
        $wanted = is_array($requested) && $requested !== [] ? $requested : self::DEFAULTS;
        $keys = array_values(array_filter(
            self::ORDER,
            fn (string $key): bool => $key === self::REQUIRED || in_array($key, $wanted, true),
        ));

        return new self($keys, [
            'governorate' => $lookups->governorates(),
            'sector' => $lookups->sectors(),
            'region' => $lookups->regions(),
            'org_task' => $lookups->orgTasks(),
        ]);
    }

    /** @return list<string> */
    public function headings(): array
    {
        return array_map(fn (string $key): string => (string) __("export.person_columns.$key"), $this->keys);
    }

    /** @return list<int> zero-based positions of the text columns */
    public function textColumns(): array
    {
        return array_keys(array_filter($this->keys, fn (string $key): bool => in_array($key, self::TEXT, true)));
    }

    /** @return list<scalar|null> */
    public function row(Person $person): array
    {
        return array_map(fn (string $key): string|int|null => $this->value($person, $key), $this->keys);
    }

    private function value(Person $person, string $key): string|int|null
    {
        return match ($key) {
            'id_status' => $person->id_status->label(),
            'gender' => $person->gender?->label(),
            'source' => $person->source->label(),
            'governorate' => $this->maps['governorate'][$person->governorate_id] ?? null,
            'sector' => $this->maps['sector'][$person->sector_id][0] ?? null,
            'region' => $this->maps['region'][$person->region_id][0] ?? null,
            'org_task' => $this->maps['org_task'][$person->org_task_id] ?? null,
            'is_verified', 'is_leadership', 'in_allowance_list' => $this->yesNo((bool) $person->{$key}),
            default => $person->{$key},
        };
    }

    private function yesNo(bool $value): string
    {
        return (string) __($value ? 'export.yes' : 'export.no');
    }
}
