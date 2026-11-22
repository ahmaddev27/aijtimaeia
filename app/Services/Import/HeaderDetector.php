<?php

namespace App\Services\Import;

use App\Enums\RoleSource;
use App\Support\ArabicNormalizer;

/**
 * Finds the header row of a sheet and resolves its columns (docs/DATA_MODEL.md 6.3).
 */
final class HeaderDetector
{
    public function __construct(private readonly ColumnContentClassifier $classifier) {}

    /**
     * @param  iterable<int, list<mixed>>  $firstRows  the leading rows keyed by their Excel row number
     *
     * @throws ImportSheetException when no header row is found
     */
    public function detect(iterable $firstRows, string $sheet): SheetLayout
    {
        $topText = null;

        foreach ($firstRows as $number => $cells) {
            if ($number > (int) config('import.max_header_row')) {
                break;
            }

            if ($this->isHeaderRow($cells)) {
                return $this->buildLayout($sheet, $number, $topText, $cells);
            }

            $topText ??= $this->singleCellText($cells);
        }

        throw ImportSheetException::headerNotFound($sheet);
    }

    /**
     * Resolves the columns that need their cells: "رقم الوطنية" alone, and columns with no title.
     *
     * @param  list<list<mixed>>  $dataRows  leading data rows of the sheet
     */
    public function completeFromContent(SheetLayout $layout, array $dataRows, RoleSource $source): SheetLayout
    {
        $taken = $layout->fieldColumns();
        $labels = [];
        $content = [];
        $warnings = [];

        foreach ($this->candidateColumns($layout, $dataRows) as $index) {
            $untitled = ! isset($layout->labels[$index]);
            $field = $this->classifier->classify(array_column($dataRows, $index), $untitled && $source === RoleSource::Allowance);

            if ($field === null || in_array($field, $taken, true)) {
                $warnings[] = ($field === null ? 'column_ignored' : 'column_conflict')." sheet={$layout->sheet} col=".($index + 1);

                continue;
            }

            $taken[$index] = $content[$index] = $field;
            $labels[$index] = $layout->labels[$index] ?? 'col_'.($index + 1);
        }

        return $layout->withContent($content, $labels, $warnings);
    }

    /** @param  list<mixed>  $cells */
    private function isHeaderRow(array $cells): bool
    {
        $fields = array_filter(array_map(HeaderSynonyms::fieldFor(...), $cells));

        return count($fields) >= (int) config('import.min_header_matches') && in_array('name', $fields, true);
    }

    /** @param  list<mixed>  $cells */
    private function singleCellText(array $cells): ?string
    {
        $filled = array_values(array_filter($cells, ColumnContentClassifier::isFilled(...)));

        return count($filled) === 1 && is_string($filled[0]) ? ArabicNormalizer::forDisplay($filled[0]) : null;
    }

    /** @param  list<mixed>  $cells */
    private function buildLayout(string $sheet, int $row, ?string $topText, array $cells): SheetLayout
    {
        $columns = [];
        $labels = [];
        $warnings = [];
        $pending = [];
        $titles = [];

        foreach ($cells as $index => $cell) {
            $label = $this->labelFor($cell, $titles);
            $label === null ? null : $labels[$index] = $label;
            $field = $this->placeField(HeaderSynonyms::fieldFor($cell), $columns);

            if ($field === false) {
                $warnings[] = "column_duplicate sheet={$sheet} col=".($index + 1);
            } elseif ($field === HeaderSynonyms::NATIONAL_NUMBER) {
                $pending[] = $index;
            } elseif ($field !== null) {
                $columns[$index] = $field;
            }
        }

        [$columns, $pending, $warnings] = $this->settleNationalNumber($sheet, $columns, $pending, $warnings);

        return new SheetLayout($sheet, $row, $topText, $columns, $labels, $pending, [], $warnings);
    }

    /**
     * The second "المسمى التنظيمي" becomes org_title_2. False means a repeated column to ignore.
     *
     * @param  array<int, string>  $columns
     */
    private function placeField(?string $field, array $columns): string|false|null
    {
        if ($field === null || $field === 'seq' || ! in_array($field, $columns, true)) {
            return $field;
        }

        return $field === 'org_title' && ! in_array('org_title_2', $columns, true) ? 'org_title_2' : false;
    }

    /**
     * "رقم الوطنية" next to "الهوية" is the phone. Alone it waits for the content classifier.
     *
     * @param  array<int, string>  $columns
     * @param  list<int>  $pending
     * @param  list<string>  $warnings
     * @return array{0: array<int, string>, 1: list<int>, 2: list<string>}
     */
    private function settleNationalNumber(string $sheet, array $columns, array $pending, array $warnings): array
    {
        if ($pending === [] || ! in_array('national_id', $columns, true)) {
            return [$columns, $pending, $warnings];
        }

        foreach ($pending as $index) {
            if (in_array('phone_primary', $columns, true)) {
                $warnings[] = "column_conflict sheet={$sheet} col=".($index + 1);

                continue;
            }
            $columns[$index] = 'phone_primary';
        }
        ksort($columns);

        return [$columns, [], $warnings];
    }

    /**
     * Cell key of a header: its text, suffixed when repeated; null for an untitled column.
     *
     * @param  array<string, int>  $titles
     */
    private function labelFor(mixed $cell, array &$titles): ?string
    {
        $title = is_string($cell) || is_int($cell) ? ArabicNormalizer::forDisplay((string) $cell) : '';

        if ($title === '') {
            return null;
        }

        $titles[$title] = ($titles[$title] ?? 0) + 1;

        return $titles[$title] === 1 ? $title : $title.'_'.$titles[$title];
    }

    /**
     * @param  list<list<mixed>>  $dataRows
     * @return list<int>
     */
    private function candidateColumns(SheetLayout $layout, array $dataRows): array
    {
        $candidates = $layout->pendingColumns;

        foreach ($dataRows as $cells) {
            foreach ($cells as $index => $cell) {
                if (! isset($layout->labels[$index]) && ColumnContentClassifier::isFilled($cell)) {
                    $candidates[] = $index;
                }
            }
        }

        $candidates = array_values(array_unique($candidates));
        sort($candidates);

        return $candidates;
    }
}
