<?php

namespace App\Services\SheetCheck;

use App\Services\Import\CaseStudies\CaseImportLookups;
use App\Support\ArabicNormalizer;

/** Turns the worksheet into the people to look for, and lists the rows that are not people. */
final class SheetRowParser
{
    private const IGNORED_LENGTH = 200;

    public function __construct(
        private readonly SheetCellParser $cells,
        private readonly SheetPersonRowDetector $kinds,
        private readonly CaseImportLookups $lookups,
    ) {}

    /**
     * @return array{rows: list<SheetRow>, ignored: list<array{row: int, text: string}>, ignoredCount: int}
     *
     * @throws SheetCheckException when the sheet holds more people than one check takes
     */
    public function parse(RawSheet $sheet, SheetColumns $columns, ?SheetProfileColumns $profile = null): array
    {
        $header = $columns->headerRow === null ? [] : ($sheet->rows[$columns->headerRow] ?? []);
        $titlesEnd = $columns->headerRow ?? $this->firstTableRow($sheet);
        $list = $profile !== null && $profile->isList();
        $rows = [];
        $ignored = [];
        $ignoredCount = 0;

        foreach ($sheet->rows as $number => $cells) {
            $kind = $this->kinds->kind($number, $cells, $header, $columns, $titlesEnd, $list);
            if ($kind === SheetPersonRowDetector::PERSON) {
                $rows[] = $this->row($number, $cells, $columns, $profile);
                count($rows) > SheetFile::MAX_PEOPLE && throw SheetCheckException::tooManyRows();
            } elseif ($kind === SheetPersonRowDetector::IGNORED) {
                $ignoredCount++;
                if (count($ignored) < SheetFile::MAX_IGNORED) {
                    $ignored[] = ['row' => $number, 'text' => $this->describe($cells)];
                }
            }
        }

        return ['rows' => $rows, 'ignored' => $ignored, 'ignoredCount' => $ignoredCount];
    }

    /** Without a header, the list starts at the first row with two filled cells; a single column has no titles. */
    private function firstTableRow(RawSheet $sheet): int
    {
        foreach ($sheet->rows as $number => $cells) {
            if (count(array_filter($cells, fn (mixed $cell): bool => ! $this->cells->blank($cell))) > 1) {
                return $number;
            }
        }

        return 0;
    }

    /** @param  list<mixed>  $cells */
    private function row(int $number, array $cells, SheetColumns $columns, ?SheetProfileColumns $profile): SheetRow
    {
        $at = fn (?int $column): mixed => $column === null ? null : ($cells[$column] ?? null);
        $list = $profile !== null && $profile->isList();
        $name = $list ? $this->cells->listName($at($columns->name)) : $this->cells->name($at($columns->name));
        $id = $this->cells->id($at($columns->id));
        $amountCell = $at($columns->amount);

        return new SheetRow(
            row: $number,
            serial: $this->cells->text($at($columns->serial)),
            name: $name,
            key: ArabicNormalizer::forSearch($name ?? ''),
            id: $id['id'],
            idText: $id['text'],
            idState: $id['state'],
            governorateId: $this->governorateId($at($columns->governorate)),
            amount: $this->cells->amount($amountCell),
            currency: $this->cells->currency($at($columns->currency)) ?? $this->cells->currency($amountCell),
            date: $list ? $this->cells->listDate($at($columns->date)) : $this->cells->date($at($columns->date)),
            phoneText: $this->cells->text($at($columns->column('phone'))),
            taskText: $this->cells->text($at($columns->column('task'))),
            dateText: $this->cells->text($at($columns->date)),
            governorateText: $this->cells->text($at($columns->governorate)),
            phoneSecondaryText: $this->cells->text($at($columns->column('phone_secondary'))),
            sectorText: $this->cells->text($at($columns->column('sector'))),
            regionText: $this->cells->text($at($columns->column('region'))),
            genderText: $this->cells->text($at($columns->column('gender'))),
        );
    }

    private function governorateId(mixed $cell): ?int
    {
        $text = $this->cells->text($cell);

        return $text === null ? null : $this->lookups->resolve($text, null, null)['governorate_id'];
    }

    /** @param  list<mixed>  $cells */
    private function describe(array $cells): string
    {
        $texts = array_filter(array_map($this->cells->text(...), $cells), fn (?string $text): bool => $text !== null);

        return mb_substr(implode(' - ', $texts), 0, self::IGNORED_LENGTH);
    }
}
