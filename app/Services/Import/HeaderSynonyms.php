<?php

namespace App\Services\Import;

use App\Support\ArabicNormalizer;

/**
 * Known column headers per logical field (docs/DATA_MODEL.md 6.3). Matching is done on forSearch().
 */
final class HeaderSynonyms
{
    /** Logical field of the national number header: a phone column with a misleading title. */
    public const NATIONAL_NUMBER = 'national_number';

    private const SYNONYMS = [
        'name' => ['الاسم', 'الاسم رباعي', 'الاسم الرباعي', 'اسم'],
        'national_id' => ['الهوية', 'رقم الهوية'],
        'phone_primary' => ['رقم جوال اساسي', 'الجوال', 'جوال', 'رقم الجوال'],
        'phone_secondary' => ['رقم جوال تيار'],
        'task' => ['المهمة', 'المهمة التنظيمية'],
        'org_title' => ['المسمى التنظيمي'],
        'region' => ['المنطقة', 'المنطقة التنظيمية'],
        'sector' => ['القاطع'],
        'governorate' => ['المحافظة'],
        'status' => ['الحالة'],
        'gender' => ['الجنس'],
        'committee' => ['اللجنة'],
        'seq' => ['م'],
        self::NATIONAL_NUMBER => ['رقم الوطنية'],
    ];

    /** @var array<string, string>|null */
    private static ?array $lookup = null;

    /** @return list<string> the headers of a logical field as they are written */
    public static function labels(string $field): array
    {
        return self::SYNONYMS[$field] ?? [];
    }

    /** The logical field a header cell stands for, or null. */
    public static function fieldFor(mixed $header): ?string
    {
        if (! is_string($header) && ! is_int($header)) {
            return null;
        }

        return self::lookup()[ArabicNormalizer::forSearch((string) $header)] ?? null;
    }

    /** @return array<string, string> */
    private static function lookup(): array
    {
        if (self::$lookup !== null) {
            return self::$lookup;
        }

        $lookup = [];
        foreach (self::SYNONYMS as $field => $labels) {
            foreach ($labels as $label) {
                $lookup[ArabicNormalizer::forSearch($label)] = $field;
            }
        }

        return self::$lookup = $lookup;
    }
}
