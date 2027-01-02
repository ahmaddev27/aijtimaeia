<?php

namespace App\Services\Martyrs\Import;

use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Services\SheetCheck\RawSheet;
use App\Support\ArabicNormalizer;

/**
 * Finds the header row by the header names, because every list has its own columns. Two things are positional: an id or
 * phone column after the agent's name belongs to the agent, and one list has no header over its date column.
 */
final class MartyrColumnsDetector
{
    private const HEADER_SEARCH_ROWS = 8;

    private const HEADERS = [
        'name' => ['الاسم الرباعي', 'الاسم رباعي', 'اسم الشهيد'],
        'id' => ['رقم الهوية', 'الهوية', 'رقم هوية الشهيد'],
        'phone' => ['رقم الجوال'],
        'title' => ['المسمى التنظيمي', 'الصفة التنظيمية', 'الصفة'],
        'martyrdom_date' => ['تاريخ الاستشهاد'],
        'marital' => ['الحالة الاجتماعية', 'الحالة الاجتماعية للشهيد'],
        'status' => ['الحالة'],
        'agent_name' => ['اسم الوكيل', 'اسم وكيل الشهيد', 'اسم وكيل', 'اسم الوصي'],
        'relation' => ['صلة القرابة'],
        'agent_id' => ['رقم هوية الوكيل', 'هوية الوكيل', 'هوية الوصي'],
        'agent_phone' => ['رقم جوال الوكيل', 'جوال الوكيل', 'جوال الوصي'],
        'displacement' => ['مكان النزوح', 'مكان نزوح الوكيل'],
        'notes' => ['ملاحظات'],
        'sector' => ['قاطع'],
        'governorate' => ['المحافظة'],
    ];

    /** @throws MartyrImportException when none of the first rows names both the martyr and the id */
    public function detect(RawSheet $sheet): MartyrColumns
    {
        $labels = $this->labels();

        foreach ($sheet->rows as $number => $cells) {
            if ($number > self::HEADER_SEARCH_ROWS) {
                break;
            }

            $indexes = $this->indexes($cells, $labels);
            if (isset($indexes['name'], $indexes['id'])) {
                return new MartyrColumns($number, $this->withUnlabelledDate($sheet, $number, $cells, $indexes));
            }
        }

        throw MartyrImportException::noHeader();
    }

    /** @return array<string, string> normalized header => field */
    private function labels(): array
    {
        $labels = [];
        foreach (self::HEADERS as $field => $headers) {
            foreach ($headers as $header) {
                $labels[ArabicNormalizer::forSearch($header)] = $field;
            }
        }

        return $labels;
    }

    /**
     * @param  list<mixed>  $cells
     * @param  array<string, string>  $labels
     * @return array<string, int>
     */
    private function indexes(array $cells, array $labels): array
    {
        $indexes = [];
        foreach ($cells as $index => $cell) {
            $field = $labels[ArabicNormalizer::forSearch($cell)] ?? null;
            if (isset($indexes['agent_name']) && ($field === 'id' || $field === 'phone')) {
                $field = 'agent_'.$field;
            }
            if ($field !== null) {
                $indexes[$field] ??= $index;
            }
        }

        return $indexes;
    }

    /**
     * @param  list<mixed>  $header
     * @param  array<string, int>  $indexes
     * @return array<string, int>
     */
    private function withUnlabelledDate(RawSheet $sheet, int $headerRow, array $header, array $indexes): array
    {
        if (isset($indexes['martyrdom_date'])) {
            return $indexes;
        }

        // The first column is the serial, and small numbers would read as Excel dates.
        for ($column = 1; $column < $sheet->width; $column++) {
            if (ArabicNormalizer::forSearch($header[$column] ?? null) === '' && $this->holdsDate($sheet, $headerRow, $column)) {
                return $indexes + ['martyrdom_date' => $column];
            }
        }

        return $indexes;
    }

    private function holdsDate(RawSheet $sheet, int $headerRow, int $column): bool
    {
        foreach ($sheet->rows as $number => $cells) {
            if ($number > $headerRow && CaseImportConverter::date($cells[$column] ?? null)->value !== null) {
                return true;
            }
        }

        return false;
    }
}
