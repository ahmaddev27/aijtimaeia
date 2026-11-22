<?php

namespace App\Services\Import;

use App\Support\ArabicNormalizer;
use App\Support\NationalId;
use App\Support\NationalIdResult;
use App\Support\PhoneNormalizer;

/**
 * The parts of a spreadsheet row the matching needs, computed once and without touching any lookup.
 */
final readonly class RowInput
{
    private const NAME_LIMIT = 190;

    /** @param  list<string>  $phones valid numbers in cell order, without repeats */
    private function __construct(
        public MappedRow $row,
        public string $name,
        public string $nameKey,
        public string $searchName,
        public NationalIdResult $id,
        public array $phones,
        public int $phonesDiscarded,
    ) {}

    /** Null for a row without a name: such a row is rejected. */
    public static function from(MappedRow $row): ?self
    {
        $name = $row->fields['name'] ?? null;

        if (! is_string($name) || $name === '') {
            return null;
        }

        $name = mb_substr($name, 0, self::NAME_LIMIT);
        [$phones, $discarded] = self::phones($row->fields);

        return new self(
            $row, $name, self::nameKey($name), ArabicNormalizer::forSearch($name),
            NationalId::inspect($row->fields['national_id'] ?? null), $phones, $discarded,
        );
    }

    /** The search form with its words sorted and joined, so word order and spacing do not matter. */
    public static function nameKey(string $name): string
    {
        $words = array_filter(explode(' ', ArabicNormalizer::forSearch($name)), fn (string $word): bool => $word !== '');
        sort($words);

        return implode('', $words);
    }

    public function firstPhone(): ?string
    {
        return $this->phones[0] ?? null;
    }

    /**
     * The primary cell may hold two numbers; the second cell holds one. A filled cell with no valid number is discarded.
     *
     * @param  array<string, mixed>  $fields
     * @return array{0: list<string>, 1: int}
     */
    private static function phones(array $fields): array
    {
        $primary = $fields['phone_primary'] ?? null;
        $secondary = $fields['phone_secondary'] ?? null;
        $found = $primary === null ? [] : PhoneNormalizer::extract($primary, 2);
        $second = $secondary === null ? null : PhoneNormalizer::normalize($secondary);
        $discarded = ($primary !== null && $found === [] ? 1 : 0) + ($secondary !== null && $second === null ? 1 : 0);

        return [array_values(array_unique($second === null ? $found : [...$found, $second])), $discarded];
    }
}
