<?php

namespace App\Services\SheetCheck;

use App\Enums\Currency;
use App\Enums\IdStatus;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Support\ArabicNormalizer;
use App\Support\BusinessTime;
use App\Support\NationalId;
use App\Support\NumericText;

/** What one cell of an uploaded list says: its text, a name, an ID, an amount, a currency or a date. */
final class SheetCellParser
{
    /** The earliest date a saved list can mean. */
    private const LIST_DATES_FROM = '1948-01-01';

    /** «1- » or «(1)» before a name, where the list is numbered in the cell itself. */
    private const NUMBERING = '/^[(\[]?\d{1,4}[)\]]?[\s\-–.\/):]*(?=\p{L})/u';

    /**
     * How a list addresses somebody before the name, with or without a sign behind it: «الشهيد القائد/», «الأخ/ت:»,
     * «الشهيد/ة». The last line may be a name as well, so it counts only before such a sign.
     */
    private const ADDRESSES = '/^(?:(?:'
        .'(?:الشهيد|المرحوم|الفقيد|القائد|المجاهد|المناضل|البطل|ال[أا]سير|الجريح|الطفل|الرضيع|الشاب)'
        .'(?:\s?\/\s?[ةه](?=[\s\/:.\-–])|[ةه])?(?:\s(?:المحرر|الميداني|الطفل|الرضيع|الشاب)[ةه]?)?'
        .'|ال[أا]خ(?:\/?ت)?|المغفور\sلها?|\(?ب[إا]ذن\sالله(?:\sتعال[ىي])?\)?'
        .'|(?:السيد|شهيد)\s?\/\s?[ةه](?=[\s\/:.\-–])'
        .'|(?:السيد[ةه]?|ش(?:هيد[ةه]?)?)(?=\s*[\/:.])'
        .')(?:\s*[\/:.\-–]+\s*|\s+))+(?=\p{L})/u';

    /** Words and signs that may stand beside a number without changing it. */
    private const CURRENCY_NOISE = '/\$|₪|دولار[اً]*|[أا]مريكي[اً]*|شيكل[اً]*|شيقل[اً]*|شواكل|usd|ils|nis/iu';

    private const USD = '/\$|دولار|usd/iu';

    private const ILS = '/₪|شيكل|شيقل|شواكل|ils|nis/iu';

    public function blank(mixed $cell): bool
    {
        return CaseImportConverter::isEmpty($cell);
    }

    /** The cell as the user reads it: a date as year-month-day, a number without float noise. */
    public function text(mixed $cell): ?string
    {
        return CaseImportConverter::shown($cell);
    }

    /** A cell without a single letter is not a name. */
    public function name(mixed $cell): ?string
    {
        $name = ArabicNormalizer::forDisplay($this->text($cell) ?? '');

        return preg_match('/\p{L}/u', $name) === 1 ? $name : null;
    }

    /** The name of a saved list goes to the registry, where neither «الشهيد» nor a number before it is part of it. */
    public function listName(mixed $cell): ?string
    {
        $name = $this->name($cell);

        return $name === null ? null : (string) preg_replace([self::NUMBERING, self::ADDRESSES], '', $name);
    }

    public function digitCount(mixed $cell): int
    {
        return (int) preg_match_all('/\d/', NumericText::prepare($this->text($cell) ?? ''));
    }

    /** @return array{id: string|null, text: string|null, state: string} state is one of the SheetRow::ID_* values */
    public function id(mixed $cell): array
    {
        $text = $this->text($cell);
        if ($text === null) {
            return ['id' => null, 'text' => null, 'state' => SheetRow::ID_NONE];
        }

        $result = NationalId::inspect($cell);
        if ($result->normalized !== null) {
            $state = $result->status === IdStatus::Valid ? SheetRow::ID_VALID : SheetRow::ID_BAD_CHECK;

            return ['id' => $result->normalized, 'text' => $text, 'state' => $state];
        }

        $padded = $this->padded($text);

        return ['id' => $padded, 'text' => $text, 'state' => $padded === null ? SheetRow::ID_UNUSABLE : SheetRow::ID_PADDED];
    }

    /** A positive amount as a decimal string; currency words and signs beside the number are dropped. */
    public function amount(mixed $cell): ?string
    {
        $text = is_int($cell) || is_float($cell) ? (string) $cell : (is_string($cell) ? $cell : '');
        $plain = CaseStudyFieldRules::plainNumber($text);
        $plain = (string) preg_replace([self::CURRENCY_NOISE, '/\s+/u'], '', $plain);
        if (! is_numeric($plain) || (float) $plain <= 0 || (float) $plain > (float) CaseStudyFieldRules::MAX_AMOUNT) {
            return null;
        }

        return sprintf('%.2F', (float) $plain);
    }

    /** A value of App\Enums\Currency; null when the cell names none or both. */
    public function currency(mixed $cell): ?string
    {
        $text = is_string($cell) ? $cell : '';
        $usd = preg_match(self::USD, $text) === 1;
        $ils = preg_match(self::ILS, $text) === 1;
        if ($usd === $ils) {
            return null;
        }

        return $usd ? Currency::Usd->value : Currency::Ils->value;
    }

    /** `Y-m-d`, from a date cell, an Excel serial or `dd-mm-yyyy` text. */
    public function date(mixed $cell): ?string
    {
        $value = CaseImportConverter::date($cell)->value;

        return is_string($value) ? $value : null;
    }

    /**
     * The date of a saved list, `Y-m-d`: also `yyyy-mm-dd` text. Null before 1948 or in the future, so a bare year
     * typed as a number, which Excel reads as a day of 1905, stays unread.
     */
    public function listDate(mixed $cell): ?string
    {
        $date = $this->yearFirst($cell) ?? $this->date($cell);

        return $date !== null && $date >= self::LIST_DATES_FROM && $date <= BusinessTime::today()->toDateString() ? $date : null;
    }

    private function yearFirst(mixed $cell): ?string
    {
        $text = is_string($cell) ? trim(NumericText::prepare($cell)) : '';
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $text, $parts) !== 1) {
            return null;
        }
        [, $year, $month, $day] = array_map(intval(...), $parts);

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /** Seven or eight digits count as an ID only when the check digit fits once the lost zeros are back. */
    private function padded(string $text): ?string
    {
        $digits = NumericText::toDigits(ltrim(NumericText::sanitize($text), "'+"));
        if ($digits === null || strlen($digits) < 7 || strlen($digits) > 8) {
            return null;
        }
        $result = NationalId::inspect(str_pad($digits, 9, '0', STR_PAD_LEFT));

        return $result->status === IdStatus::Valid ? $result->normalized : null;
    }
}
