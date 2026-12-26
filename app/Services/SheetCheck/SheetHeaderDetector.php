<?php

namespace App\Services\SheetCheck;

use App\Services\Import\CaseStudies\CaseImportConverter;
use App\Support\ArabicNormalizer;

/**
 * Knows the words a header is written with and finds the header row. Every comparison is between whole words after
 * ArabicNormalizer::forSearch, so «ام» never matches inside «الكامل».
 */
final class SheetHeaderDetector
{
    private const SCAN_ROWS = 30;

    private const EXACT_NAMES = [
        'الاسم', 'اسم', 'الاسم رباعي', 'الاسم الرباعي', 'اسم المستفيد', 'المستفيد', 'الاسم الكامل', 'الاسم كاملا',
        'اسم المستفيد رباعي', 'الاسم الثلاثي', 'الاسم الخماسي', 'اسم المواطن', 'اسم الاخ',
    ];

    private const NAME_WORDS = ['اسم', 'الاسم'];

    /** A column headed like this is about somebody else: it never wins the name or the ID by itself. */
    private const OTHER_PERSON = [
        'الزوجة', 'زوجة', 'الزوج', 'زوج', 'المندوب', 'مندوب', 'المستلم', 'المستلم عن', 'الوكيل', 'وكيل', 'الام', 'ام',
        'تم بواسطة', 'بواسطة',
    ];

    private const EXACT_IDS = ['الهوية', 'رقم الهوية', 'هوية', 'الرقم الوطني', 'رقم الوطنية', 'ID'];

    private const SERIALS = ['الرقم', 'م', 'رقم', 'مسلسل', 'التسلسل'];

    private const SERIAL_SIGN = '#';

    /** Role => words or phrases a header may hold. */
    private const WORDS = [
        'id' => ['الهوية', 'هوية', 'الرقم الوطني', 'رقم الوطنية', 'ID'],
        'governorate' => ['المحافظة', 'محافظة'],
        'amount' => ['المبلغ', 'مبلغ', 'القيمة', 'قيمة'],
        'currency' => ['العملة', 'عملة'],
        'date' => ['التاريخ', 'تاريخ'],
    ];

    private const NOT_A_PAYMENT_DATE = ['الميلاد', 'ميلاد'];

    /** @var array<string, string> phrase => its search form: the same lists are compared with every row of the sheet */
    private array $forms = [];

    /** @param  string  $role  'serial' or a key of SheetColumns::ROLES other than 'name' */
    public function matches(string $role, mixed $cell): bool
    {
        $key = $this->key($cell);
        if ($role === 'serial') {
            return $this->isOneOf($key, self::SERIALS) || trim($this->shown($cell)) === self::SERIAL_SIGN;
        }
        if ($role === 'date' && $this->holds($key, self::NOT_A_PAYMENT_DATE)) {
            return false;
        }

        return $this->holds($key, self::WORDS[$role] ?? []);
    }

    /** 2 = a name header as it is usually written, 1 = it says «اسم», 0 = nothing, -1 = it is about somebody else. */
    public function nameScore(mixed $cell): int
    {
        $key = $this->key($cell);

        return match (true) {
            $this->holds($key, self::OTHER_PERSON) => -1,
            $this->isOneOf($key, self::EXACT_NAMES) => 2,
            $this->holds($key, self::NAME_WORDS) => 1,
            default => 0,
        };
    }

    public function aboutOtherPerson(mixed $cell): bool
    {
        return $this->holds($this->key($cell), self::OTHER_PERSON);
    }

    /** The Excel row number of the header, or null when the sheet has none. */
    public function headerRow(RawSheet $sheet): ?int
    {
        $top = array_slice($sheet->rows, 0, self::SCAN_ROWS, true);

        return $this->firstRow($top, fn (array $cells): bool => $this->hasListedHeader($cells))
            ?? $this->firstRow($top, fn (array $cells): bool => $this->countHeaderWords($cells) >= 2);
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @param  callable(list<mixed>): bool  $accepts
     */
    private function firstRow(array $rows, callable $accepts): ?int
    {
        foreach ($rows as $number => $cells) {
            if ($accepts($cells)) {
                return $number;
            }
        }

        return null;
    }

    /** @param  list<mixed>  $cells */
    private function hasListedHeader(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($this->nameScore($cell) === 2 || $this->isOneOf($this->key($cell), self::EXACT_IDS)) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<mixed>  $cells */
    private function countHeaderWords(array $cells): int
    {
        return count(array_filter($cells, fn (mixed $cell): bool => $this->isHeaderWord($cell)));
    }

    /** A cell with digits is data or a title with a date, never a header. */
    private function isHeaderWord(mixed $cell): bool
    {
        $key = $this->key($cell);
        if (preg_match('/\d/', $key) === 1) {
            return false;
        }
        if ($this->holds($key, self::NAME_WORDS)) {
            return true;
        }
        foreach (['serial', ...array_keys(self::WORDS)] as $role) {
            if ($this->matches($role, $cell)) {
                return true;
            }
        }

        return false;
    }

    private function shown(mixed $cell): string
    {
        return CaseImportConverter::shown($cell) ?? '';
    }

    private function key(mixed $cell): string
    {
        return ArabicNormalizer::forSearch($this->shown($cell));
    }

    /** @param  list<string>  $phrases */
    private function isOneOf(string $key, array $phrases): bool
    {
        return $key !== '' && in_array($key, array_map($this->form(...), $phrases), true);
    }

    /** @param  list<string>  $phrases */
    private function holds(string $key, array $phrases): bool
    {
        foreach ($phrases as $phrase) {
            if (str_contains(" {$key} ", " {$this->form($phrase)} ")) {
                return true;
            }
        }

        return false;
    }

    private function form(string $phrase): string
    {
        return $this->forms[$phrase] ??= ArabicNormalizer::forSearch($phrase);
    }
}
