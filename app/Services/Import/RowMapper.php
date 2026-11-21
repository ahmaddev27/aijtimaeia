<?php

namespace App\Services\Import;

use App\Enums\RoleSource;
use App\Support\ArabicNormalizer;
use DateTimeInterface;

/**
 * Turns the cells of one data row into a MappedRow. Each source adds its own rules.
 */
abstract class RowMapper
{
    /** Fields kept as the raw cell so NationalId and PhoneNormalizer see the original value. */
    private const RAW_FIELDS = ['national_id', 'phone_primary', 'phone_secondary'];

    private const TEXT_FIELDS = ['task', 'org_title', 'org_title_2', 'region', 'sector', 'governorate', 'committee'];

    abstract public function source(): RoleSource;

    /** @param  list<mixed>  $cells */
    public function map(SheetLayout $layout, int $rowNumber, array $cells): ?MappedRow
    {
        $cleaned = $this->cleanCells($cells);

        if ($cleaned === []) {
            return null;
        }

        $fields = $this->fields($layout, $cells);
        $warnings = [];
        $fields = $this->refine($fields, $layout, $warnings);

        return new MappedRow(
            $this->source(), $layout->sheet, $rowNumber,
            $this->labelledCells($layout, $cleaned), $fields,
            hash('sha256', json_encode($cleaned, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
            $warnings,
        );
    }

    /**
     * Source specific adjustments (committee fallbacks, gender).
     *
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $warnings
     * @return array<string, mixed>
     */
    protected function refine(array $fields, SheetLayout $layout, array &$warnings): array
    {
        $fields['gender'] = null;

        return $fields;
    }

    /**
     * Non-blank cells by column index, as text for hashing and storing.
     *
     * @param  list<mixed>  $cells
     * @return array<int, mixed>
     */
    private function cleanCells(array $cells): array
    {
        $cleaned = [];

        foreach ($cells as $index => $cell) {
            if (! ColumnContentClassifier::isFilled($cell)) {
                continue;
            }

            $cleaned[$index] = match (true) {
                is_string($cell) => ArabicNormalizer::forDisplay($cell),
                $cell instanceof DateTimeInterface => $cell->format('Y-m-d H:i:s'),
                is_float($cell) && floor($cell) === $cell && abs($cell) < 1e15 => sprintf('%.0f', $cell),
                is_scalar($cell) => $cell,
                default => json_encode($cell),
            };
        }

        return $cleaned;
    }

    /**
     * @param  array<int, mixed>  $cleaned
     * @return array<string, mixed>
     */
    private function labelledCells(SheetLayout $layout, array $cleaned): array
    {
        $labelled = [];

        foreach ($cleaned as $index => $value) {
            $labelled[$layout->labels[$index] ?? 'col_'.($index + 1)] = $value;
        }

        return $labelled;
    }

    /**
     * @param  list<mixed>  $cells
     * @return array<string, mixed>
     */
    private function fields(SheetLayout $layout, array $cells): array
    {
        $fields = array_fill_keys(
            ['name', 'national_id', 'phone_primary', 'phone_secondary', 'task', 'org_title', 'org_title_2',
                'region', 'sector', 'governorate', 'committee', 'gender'],
            null,
        );
        $fields['is_verified'] = false;

        foreach ($layout->fieldColumns() as $index => $field) {
            $value = $cells[$index] ?? null;

            if ($field === 'status') {
                $fields['is_verified'] = $this->isVerified($value);
            } elseif ($field === 'gender') {
                $fields['gender'] = $this->text($value);
            } elseif (in_array($field, self::RAW_FIELDS, true)) {
                $fields[$field] = ColumnContentClassifier::isFilled($value) ? $value : null;
            } elseif ($field === 'name' || in_array($field, self::TEXT_FIELDS, true)) {
                $fields[$field] = $this->text($value);
            }
        }

        return $fields;
    }

    private function isVerified(mixed $value): bool
    {
        return is_string($value)
            && ArabicNormalizer::forSearch($value) === ArabicNormalizer::forSearch((string) config('import.verified_status'));
    }

    protected function text(mixed $value): ?string
    {
        if (! ColumnContentClassifier::isFilled($value) || ! (is_scalar($value))) {
            return null;
        }

        $text = ArabicNormalizer::forDisplay((string) $value);

        return $text === '' ? null : $text;
    }
}
