<?php

namespace App\Services\Import\CaseStudies;

use App\Support\ArabicNormalizer;

/**
 * The columns of the case-study import template (issue #253). The order in the file is free: a header is matched by
 * its text after ArabicNormalizer, so a missing hamza or an extra space does not matter.
 */
final class CaseImportColumns
{
    public const SHEET = 'دراسات الحالة';

    public const MAX_ROWS = 500;

    /** Empty rows count too, so a sheet formatted down to the last row cannot make the reader run for long. */
    public const MAX_PHYSICAL_ROWS = 2000;

    /**
     * Every header the import code knows, the governorate's own template included (it keeps its own subset, #263). The
     * case-study template is `TEMPLATE`: the other headers belong to the template from before the owner's request of
     * 2026-12-21 and are refused when a file still has them.
     *
     * @var array<string, string> column key => header
     */
    public const HEADERS = [
        'national_id' => 'رقم الهوية',
        'full_name' => 'الاسم الرباعي',
        'gender' => 'الجنس',
        'birth_date' => 'تاريخ الميلاد',
        'marital_status' => 'الحالة الاجتماعية',
        'phone_primary' => 'رقم الجوال',
        'address' => 'العنوان',
        'governorate' => 'المحافظة',
        'sector' => 'القاطع',
        'region' => 'المنطقة',
        'task_title' => 'المهمة',
        'family_size' => 'عدد أفراد الأسرة',
        'housing_type' => 'نوع السكن',
        'housing_condition' => 'حالة السكن',
        'rent_amount' => 'قيمة الإيجار',
        'rent_currency' => 'عملة الإيجار',
        'case_description' => 'وصف الحالة',
        'sender' => 'الجهة المرسلة',
        'amount' => 'المبلغ',
        'currency' => 'العملة',
        'disbursement_source' => 'جهة الصرف',
    ];

    /** @var list<string> the columns of the case-study import template, in the order of the file (A to J) */
    public const TEMPLATE = [
        'full_name', 'national_id', 'phone_primary', 'amount', 'currency',
        'governorate', 'disbursement_source', 'sender', 'gender', 'marital_status',
    ];

    /** The columns every file needs; a file of disbursed studies also needs the amount and its currency. */
    public const REQUIRED = ['national_id', 'governorate', 'sender'];

    /** @var list<string> */
    public const REQUIRED_DISBURSED = ['amount', 'currency'];

    /** @return list<string> */
    public static function requiredFor(CaseImportMode $mode): array
    {
        return $mode->disbursed() ? [...self::REQUIRED, ...self::REQUIRED_DISBURSED] : self::REQUIRED;
    }

    /**
     * Matches the header row to the keys.
     *
     * @param  list<mixed>  $cells  the header row
     * @param  list<string>|null  $keys  the columns the template has; the case-study template's when null (the governorate's own template has others, #263)
     * @param  list<string>|null  $required  the columns that must be present; the usual ones when null
     * @return array{map: array<int, string>, errors: list<string>} column index => key, and the file-level errors (no cell text is echoed)
     */
    public static function resolve(array $cells, ?array $keys = null, ?array $required = null): array
    {
        $headers = array_intersect_key(self::HEADERS, array_flip($keys ?? self::TEMPLATE));
        $byHeader = array_flip(array_map(fn (string $header): string => ArabicNormalizer::forSearch($header), $headers));
        $map = [];
        $errors = [];

        if ($keys === null && self::hasOldTemplateColumn($cells)) {
            return ['map' => [], 'errors' => [(string) __('case_study_import.errors.old_template')]];
        }

        foreach ($cells as $index => $cell) {
            $text = ArabicNormalizer::forSearch(is_scalar($cell) ? (string) $cell : '');
            if ($text === '') {
                continue;
            }
            $key = $byHeader[$text] ?? null;
            $key === null && $errors[] = __('case_study_import.errors.unknown_column', ['column' => self::letter($index)]);
            $key !== null && in_array($key, $map, true) && $errors[] = __('case_study_import.errors.duplicate_column', ['column' => self::HEADERS[$key]]);
            $key !== null && $map[$index] = $key;
        }

        return ['map' => $map, 'errors' => [...$errors, ...self::missing($map, $required ?? self::REQUIRED)]];
    }

    /**
     * A header of the template from before the owner's request: the file must be made again with the new template.
     *
     * @param  list<mixed>  $cells
     */
    private static function hasOldTemplateColumn(array $cells): bool
    {
        $old = array_diff_key(self::HEADERS, array_flip(self::TEMPLATE));
        $oldHeaders = array_map(fn (string $header): string => ArabicNormalizer::forSearch($header), $old);

        foreach ($cells as $cell) {
            $text = ArabicNormalizer::forSearch(is_scalar($cell) ? (string) $cell : '');
            if ($text !== '' && in_array($text, $oldHeaders, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, string>  $map
     * @param  list<string>  $required
     * @return list<string>
     */
    private static function missing(array $map, array $required): array
    {
        $missing = array_diff($required, $map);

        return array_values(array_map(fn (string $key): string => self::missingMessage($key), $missing));
    }

    /** A file made with the template from before the sender column gets a message that says what to do. */
    private static function missingMessage(string $key): string
    {
        return (string) ($key === 'sender'
            ? __('case_study_import.errors.missing_sender_column', ['column' => self::HEADERS[$key]])
            : __('case_study_import.errors.missing_column', ['column' => self::HEADERS[$key]]));
    }

    /** The spreadsheet letter of a zero-based column index: 0 is A, 26 is AA. */
    public static function letter(int $index): string
    {
        $letter = '';
        for ($number = $index + 1; $number > 0; $number = intdiv($number - 1, 26)) {
            $letter = chr(65 + ($number - 1) % 26).$letter;
        }

        return $letter;
    }
}
