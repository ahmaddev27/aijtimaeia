<?php

namespace App\Services\Search;

/**
 * The columns of the person results table. The allow-list is the only source of truth for what a user
 * may save in users.ui_preferences and for what the page receives.
 */
final class PersonColumns
{
    /** Always sent and always shown: the row identity. */
    public const REQUIRED = 'full_name';

    /** key => Arabic label, in display order. */
    public const LABELS = [
        'full_name' => 'الاسم',
        'national_id' => 'رقم الهوية',
        'id_status' => 'حالة الهوية',
        'gender' => 'الجنس',
        'phone_primary' => 'الجوال',
        'phone_secondary' => 'جوال بديل',
        'governorate' => 'المحافظة',
        'sector' => 'القاطع',
        'region' => 'المنطقة',
        'org_task' => 'المهمة',
        'is_verified' => 'موثّق',
        'is_leadership' => 'هيئة القيادة',
        'in_allowance_list' => 'كشف النثرية',
        'source' => 'المصدر',
    ];

    public const DEFAULTS = ['full_name', 'national_id', 'phone_primary', 'governorate', 'sector', 'region', 'org_task'];

    /** The organisational columns every export carries, hidden on screen or not (#358). */
    public const STRUCTURE = ['governorate', 'sector', 'region', 'org_task'];

    /** @return list<string> */
    public static function allowed(): array
    {
        return array_keys(self::LABELS);
    }

    /**
     * Saved choice, cleaned: unknown names dropped, display order kept, the required column forced in.
     *
     * @return list<string>
     */
    public static function resolve(mixed $saved): array
    {
        if (! is_array($saved) || $saved === []) {
            return self::DEFAULTS;
        }

        $chosen = array_values(array_filter(
            self::allowed(),
            fn (string $key): bool => $key === self::REQUIRED || in_array($key, $saved, true),
        ));

        return $chosen;
    }

    /**
     * The visible columns of an export: the user's choice plus the organisational columns, in display order.
     *
     * @return list<string>
     */
    public static function forExport(mixed $saved): array
    {
        $keys = self::resolve($saved);

        return array_values(array_filter(
            self::allowed(),
            fn (string $key): bool => in_array($key, $keys, true) || in_array($key, self::STRUCTURE, true),
        ));
    }

    /** @return list<array{key: string, label: string, required: bool}> */
    public static function options(): array
    {
        return array_map(
            fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'required' => $key === self::REQUIRED],
            array_keys(self::LABELS),
            self::LABELS,
        );
    }
}
