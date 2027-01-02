<?php

namespace App\Services\Export;

use App\Models\Person;
use App\Services\Lookups\LookupMapCache;
use App\Services\Search\PersonColumns;
use App\Support\CouncilMembership;

/**
 * The columns the person export can carry. The keys and labels are those of the results table (PersonColumns), so the
 * user's visible columns pass straight through.
 */
final class PersonExportColumns
{
    /** Columns whose digits must stay text so a leading zero survives (national ID, phones). */
    private const TEXT = ['national_id', 'phone_primary', 'phone_secondary'];

    /**
     * @param  list<string>  $keys  in display order, already cleaned
     * @param  array<string, array<int, mixed>>  $maps  the lookup maps, read once: a cache read per cell would cost minutes
     */
    private function __construct(public readonly array $keys, private readonly array $maps) {}

    /** @param  mixed  $requested  the user's saved visible columns; PersonColumns cleans them like the results table does and adds the organisational columns */
    public static function for(mixed $requested, LookupMapCache $lookups): self
    {
        $keys = PersonColumns::forExport($requested);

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
        return array_map(fn (string $key): string => PersonColumns::LABELS[$key], $this->keys);
    }

    /** @return list<int> zero-based positions of the text columns */
    public function textColumns(): array
    {
        return array_keys(array_filter($this->keys, fn (string $key): bool => in_array($key, self::TEXT, true)));
    }

    /**
     * @param  list<string>  $councilTitles  the person's council role titles, read per batch by the caller
     * @return list<scalar|null>
     */
    public function row(Person $person, array $councilTitles = []): array
    {
        return array_map(fn (string $key): string|int|null => $key === 'org_task'
            ? CouncilMembership::label($this->maps['org_task'][$person->org_task_id] ?? null, $councilTitles)
            : $this->value($person, $key), $this->keys);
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
            'is_verified', 'is_leadership', 'in_allowance_list' => $this->yesNo((bool) $person->{$key}),
            default => $person->{$key},
        };
    }

    private function yesNo(bool $value): string
    {
        return (string) __($value ? 'export.yes' : 'export.no');
    }
}
