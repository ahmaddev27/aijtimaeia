<?php

namespace App\Services\Import\CaseStudies;

use App\Enums\Currency;
use App\Enums\Gender;
use App\Enums\HousingType;
use App\Enums\MaritalStatus;
use App\Services\CaseStudies\CaseStudyFieldRules;
use App\Support\ArabicNormalizer;
use App\Support\BusinessTime;
use App\Support\NationalId;
use App\Support\NationalIdResult;
use App\Support\NumericText;
use App\Support\PhoneNormalizer;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The conversions of the cells of the import (issue #253), pure functions of the cell value so they are unit-tested
 * one by one. An empty cell is `ok(null)`; the caller decides whether the column is required.
 */
final class CaseImportConverter
{
    private const EXCEL_EPOCH = '1899-12-30';

    public static function isEmpty(mixed $cell): bool
    {
        return $cell === null || (is_string($cell) && trim($cell) === '');
    }

    public static function text(mixed $cell, int $max): CellResult
    {
        if (self::isEmpty($cell)) {
            return CellResult::ok(null);
        }
        if (! is_scalar($cell) || is_bool($cell)) {
            return CellResult::fail((string) __('case_study_import.errors.invalid_text'));
        }
        $text = trim(NumericText::prepare(self::plain($cell)));

        return mb_strlen($text) > $max
            ? CellResult::fail((string) __('case_study_import.errors.too_long', ['max' => $max]))
            : CellResult::ok($text);
    }

    /** The sender's text: one line of plain text, as long as the form allows (CaseStudyFieldRules::senderRules). */
    public static function sender(mixed $cell): CellResult
    {
        $result = self::text($cell, 150);

        return $result->value !== null && preg_match('/[<>\p{Cc}]/u', $result->value) === 1
            ? CellResult::fail((string) __('case_study_create.errors.sender_name_invalid'))
            : $result;
    }

    /** A number typed into a text column comes back without the float noise, an id for example. */
    private static function plain(int|float|string $cell): string
    {
        return is_float($cell) && floor($cell) === $cell && abs($cell) < 1e15 ? sprintf('%.0f', $cell) : (string) $cell;
    }

    /** The text of a cell as the page shows it for a correction: a date as year-month-day, a number without float noise, nothing for an empty or non-text cell. */
    public static function shown(mixed $cell): ?string
    {
        $text = match (true) {
            $cell instanceof DateTimeInterface => $cell->format('Y-m-d'),
            is_int($cell), is_float($cell), is_string($cell) => trim(self::plain($cell)),
            default => '',
        };

        return $text === '' ? null : mb_substr($text, 0, 5000);
    }

    /** An id that lost its leading zeros in Excel (one to eight digits) is padded back to nine. */
    public static function nationalId(mixed $cell): NationalIdResult
    {
        $digits = is_scalar($cell) && ! is_bool($cell) ? NumericText::toDigits(NumericText::sanitize(self::plain($cell))) : null;
        $short = $digits !== null && strlen($digits) >= 1 && strlen($digits) <= 8;

        return NationalId::inspect($short ? str_pad($digits, 9, '0', STR_PAD_LEFT) : $cell);
    }

    public static function phone(mixed $cell): CellResult
    {
        if (self::isEmpty($cell)) {
            return CellResult::ok(null);
        }
        $phone = PhoneNormalizer::normalize($cell);

        return $phone === null ? CellResult::fail((string) __('case_study_import.errors.invalid_phone')) : CellResult::ok($phone);
    }

    /** A date cell, an Excel serial number, or `dd-mm-yyyy` text; the result is `Y-m-d`. */
    public static function date(mixed $cell): CellResult
    {
        if (self::isEmpty($cell)) {
            return CellResult::ok(null);
        }
        $date = self::toDate($cell);

        return $date === null || $date->toDateString() <= '1900-01-01' || $date->toDateString() > BusinessTime::today()->toDateString()
            ? CellResult::fail((string) __('case_study_import.errors.invalid_date'))
            : CellResult::ok($date->toDateString());
    }

    private static function toDate(mixed $cell): ?CarbonImmutable
    {
        return match (true) {
            $cell instanceof DateTimeInterface => CarbonImmutable::instance($cell)->startOfDay(),
            is_int($cell), is_float($cell) => self::fromSerial((float) $cell),
            is_string($cell) => self::fromText(NumericText::prepare(trim($cell))),
            default => null,
        };
    }

    private static function fromSerial(float $serial): ?CarbonImmutable
    {
        return $serial >= 1 && $serial < 2958466 ? CarbonImmutable::parse(self::EXCEL_EPOCH)->addDays((int) floor($serial)) : null;
    }

    private static function fromText(string $text): ?CarbonImmutable
    {
        if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $text, $m) !== 1 || ! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }

        return CarbonImmutable::create((int) $m[3], (int) $m[2], (int) $m[1])->startOfDay();
    }

    public static function gender(mixed $cell): CellResult
    {
        return self::fromList($cell, self::labels(Gender::cases(), fn (Gender $case): array => [$case->label()]));
    }

    public static function maritalStatus(mixed $cell): CellResult
    {
        return self::fromList($cell, self::labels(MaritalStatus::cases(), fn (MaritalStatus $case): array => [
            $case->label(Gender::Male), $case->label(Gender::Female), $case->label(),
        ]));
    }

    public static function housingType(mixed $cell): CellResult
    {
        return self::fromList($cell, self::labels(HousingType::cases(), fn (HousingType $case): array => [$case->label()]));
    }

    /** The Arabic label or the code. */
    public static function currency(mixed $cell): CellResult
    {
        return self::fromList($cell, self::labels(Currency::cases(), fn (Currency $case): array => [$case->label(), $case->value]));
    }

    /**
     * @template T of \BackedEnum
     *
     * @param  list<T>  $cases
     * @param  callable(T): list<string>  $names  the accepted spellings of a case
     * @return array<string, string> normalized spelling => stored value
     */
    private static function labels(array $cases, callable $names): array
    {
        $map = [];
        foreach ($cases as $case) {
            foreach ($names($case) as $name) {
                $map[ArabicNormalizer::forSearch($name)] = (string) $case->value;
            }
        }

        return $map;
    }

    /** @param  array<string, string>  $map */
    private static function fromList(mixed $cell, array $map): CellResult
    {
        if (self::isEmpty($cell)) {
            return CellResult::ok(null);
        }
        $value = is_scalar($cell) ? ($map[ArabicNormalizer::forSearch((string) $cell)] ?? null) : null;

        return $value === null ? CellResult::fail((string) __('case_study_import.errors.not_allowed')) : CellResult::ok($value);
    }

    public static function familySize(mixed $cell): CellResult
    {
        $number = self::number($cell);

        return $number === null || $number !== floor($number) || $number < 1 || $number > 99
            ? CellResult::fail((string) __('case_study_import.errors.invalid_family_size'))
            : CellResult::ok((int) $number);
    }

    /** A positive amount with at most two decimals, as the decimal text the column stores. */
    public static function amount(mixed $cell): CellResult
    {
        $number = self::number($cell);

        return $number === null || $number <= 0 || $number > (float) CaseStudyFieldRules::MAX_AMOUNT || abs(round($number, 2) - $number) > 1e-9
            ? CellResult::fail((string) __('case_study_import.errors.invalid_amount'))
            : CellResult::ok(sprintf('%.2F', $number));
    }

    private static function number(mixed $cell): ?float
    {
        $plain = match (true) {
            is_int($cell), is_float($cell) => (string) $cell,
            is_string($cell) => CaseStudyFieldRules::plainNumber($cell),
            default => '',
        };

        return is_numeric($plain) && is_finite((float) $plain) ? (float) $plain : null;
    }
}
