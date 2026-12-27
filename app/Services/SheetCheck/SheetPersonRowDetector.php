<?php

namespace App\Services\SheetCheck;

use App\Support\ArabicNormalizer;

/**
 * Tells the people of the sheet apart from its titles, totals and signatures. Whatever could be a person and is not
 * taken as one is reported as ignored, never dropped in silence.
 */
final class SheetPersonRowDetector
{
    public const PERSON = 'person';

    public const IGNORED = 'ignored';

    /** The header, a repeated header, or a row that says nothing in the chosen columns. */
    public const SKIP = 'skip';

    /** An ID cell with fewer digits cannot name anybody. */
    private const ID_DIGITS = 5;

    private const TOTAL_WORDS = [
        'المجموع', 'مجموع', 'الاجمالي', 'اجمالي', 'العدد', 'عدد', 'المبلغ', 'مبلغ', 'المتبقي', 'الرصيد',
    ];

    /** A whole cell only: «اعتماد» is a first name, and a name may start like a title. */
    private const SIGNATURES = [
        'التوقيع', 'توقيع', 'رئيس اللجنة', 'أمين الصندوق', 'أمين السر', 'المدير المالي', 'المحاسب', 'المدقق', 'ملاحظة', 'ملاحظات',
    ];

    /** How the title of a list or of a group in it begins, with «ال» or without; nobody's name does. */
    private const TITLE_WORDS = [
        'كشف', 'قائمة', 'اسم', 'شهداء', 'محافظة', 'قطاع', 'منطقة', 'مدينة', 'بلدة', 'قرية', 'مخيم', 'حي', 'كتيبة', 'شعبة', 'لجنة',
        'مجموعة', 'عام', 'سنة',
    ];

    private const LIST_TITLE = 'أسماء الشهداء';

    /** @var list<string> */
    private readonly array $totalWords;

    /** @var list<string> */
    private readonly array $signatures;

    /** @var list<string> */
    private readonly array $titleWords;

    public function __construct(
        private readonly SheetCellParser $cells,
        private readonly SheetHeaderDetector $headers,
    ) {
        $this->totalWords = array_map(ArabicNormalizer::forSearch(...), self::TOTAL_WORDS);
        $this->signatures = array_map(ArabicNormalizer::forSearch(...), self::SIGNATURES);
        $this->titleWords = array_map(ArabicNormalizer::forSearch(...), self::TITLE_WORDS);
    }

    /**
     * @param  list<mixed>  $row  the cells of the row
     * @param  list<mixed>  $header  the cells of the header row, empty without one
     * @param  int  $titlesEnd  the rows before this Excel row are titles
     * @param  bool  $list  a saved list adds whom it does not know, so a title inside it must not pass for a person
     * @return self::PERSON|self::IGNORED|self::SKIP
     */
    public function kind(int $number, array $row, array $header, SheetColumns $columns, int $titlesEnd, bool $list = false): string
    {
        if ($number === $columns->headerRow) {
            return self::SKIP;
        }
        if ($number < $titlesEnd) {
            return self::IGNORED;
        }

        $name = $this->cells->name($this->cell($row, $columns->name));
        $idCell = $this->cell($row, $columns->id);
        $usable = $this->cells->id($idCell)['id'] !== null;
        if (! $usable && $this->repeatsHeader($row, $header, $columns)) {
            return self::SKIP;
        }
        if ($name === null && $this->cells->digitCount($idCell) < self::ID_DIGITS) {
            return $this->holdsAny($row, array_values($columns->chosen())) ? self::IGNORED : self::SKIP;
        }
        if (! $usable && $name !== null && ($this->isTotalOrSignature($name) || ($list && $this->isTitle($name)))) {
            return self::IGNORED;
        }

        return $this->isStrayText($name, $row, $columns) ? self::IGNORED : self::PERSON;
    }

    /**
     * @param  list<mixed>  $row
     * @param  list<mixed>  $header
     */
    private function repeatsHeader(array $row, array $header, SheetColumns $columns): bool
    {
        $column = $this->cells->blank($this->cell($row, $columns->name)) ? $columns->id : $columns->name;
        $text = $this->cells->text($this->cell($row, $column));
        if ($text === null) {
            return false;
        }
        if ($column === $columns->name && $this->headers->nameScore($text) === 2) {
            return true;
        }
        $title = $this->cells->text($this->cell($header, $column));

        return $title !== null && ArabicNormalizer::forSearch($title) === ArabicNormalizer::forSearch($text);
    }

    private function isTotalOrSignature(string $name): bool
    {
        $key = ArabicNormalizer::forSearch($name);
        $first = explode(' ', $key)[0];

        return in_array($first, $this->totalWords, true) || in_array($key, $this->signatures, true);
    }

    private function isTitle(string $name): bool
    {
        $key = ArabicNormalizer::forSearch($name);

        return in_array((string) preg_replace('/^ال/u', '', explode(' ', $key)[0]), $this->titleWords, true)
            || str_starts_with("{$key} ", ArabicNormalizer::forSearch(self::LIST_TITLE).' ');
    }

    /**
     * In a numbered list, a short unnumbered text with no ID and no payment data beside it is a note, not a person.
     * Words in the amount column are not payment data: notes often run into it.
     *
     * @param  list<mixed>  $row
     */
    private function isStrayText(?string $name, array $row, SheetColumns $columns): bool
    {
        return $columns->serial !== null
            && $this->cells->blank($this->cell($row, $columns->serial))
            && $this->cells->digitCount($this->cell($row, $columns->id)) < self::ID_DIGITS
            && count(explode(' ', (string) $name)) < 3
            && ! $this->holdsAny($row, [$columns->governorate, $columns->date, ...array_values($columns->extra)])
            && ! $this->holdsAmount($this->cell($row, $columns->amount));
    }

    /** A lone question mark stands for an amount still unknown, so the row stays a person. */
    private function holdsAmount(mixed $cell): bool
    {
        return $this->cells->digitCount($cell) > 0 || in_array($this->cells->text($cell), ['?', '؟'], true);
    }

    /**
     * @param  list<mixed>  $row
     * @param  list<int|null>  $columns
     */
    private function holdsAny(array $row, array $columns): bool
    {
        foreach ($columns as $column) {
            if (! $this->cells->blank($this->cell($row, $column))) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<mixed>  $row */
    private function cell(array $row, ?int $column): mixed
    {
        return $column === null ? null : ($row[$column] ?? null);
    }
}
