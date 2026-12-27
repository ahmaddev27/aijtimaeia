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

    /** Whom a list often names beside its people. They may be its people as well: «اسم الأرملة» in a list of widows. */
    private const RELATIVES = [
        'ولي', 'الولي', 'وليه', 'الوصي', 'وصي', 'ذوي', 'ذويه', 'الأهل', 'أهل', 'أهله', 'الأقارب', 'أقارب', 'القريب', 'قريب', 'قريبه',
        'الوالد', 'والد', 'الوالدة', 'والدة', 'والدته', 'الأب', 'أب', 'أبو الشهيد', 'الابن', 'ابن', 'الابنة', 'ابنة', 'ابنته',
        'الأبناء', 'أبناء', 'الأولاد', 'أولاد', 'الأرملة', 'أرملة', 'أرملته', 'زوجته', 'زوجها', 'الشقيق', 'شقيق', 'الشقيقة', 'شقيقة',
        'شقيقته', 'الوريث', 'وريث', 'الورثة', 'ورثة', 'الكفيل', 'كفيل', 'الكافل', 'كافل', 'المعيل', 'معيل', 'رب', 'ربة',
    ];

    /** The name of the mother tells who somebody is, so what stands behind it is still theirs. */
    private const MOTHER = ['الأم', 'أم', 'الوالدة', 'والدة', 'والدته'];

    private const EXACT_IDS = ['الهوية', 'رقم الهوية', 'هوية', 'الرقم الوطني', 'رقم الوطنية', 'ID'];

    private const SERIALS = ['الرقم', 'م', 'رقم', 'مسلسل', 'التسلسل'];

    private const SERIAL_SIGN = '#';

    /** The joined forms are for «مكان وتاريخ الاستشهاد». */
    private const DATE_WORDS = ['التاريخ', 'تاريخ', 'والتاريخ', 'وتاريخ'];

    private const NOT_A_PAYMENT_DATE = ['الميلاد', 'ميلاد'];

    /** @var array<string, string> phrase => its search form: the same lists are compared with every row of the sheet */
    private array $forms = [];

    /** @param  string  $role  'serial' or a role of the profile other than 'name' */
    public function matches(string $role, mixed $cell, ?SheetProfileColumns $profile = null): bool
    {
        $key = $this->key($cell);
        if ($role === 'serial') {
            return $this->isOneOf($key, self::SERIALS) || trim($this->shown($cell)) === self::SERIAL_SIGN;
        }
        if ($role === 'date' && $this->holds($key, self::NOT_A_PAYMENT_DATE)) {
            return false;
        }

        return $this->holds($key, ($profile ?? SheetProfileColumns::payments())->words($role));
    }

    /**
     * 3 = it names whom the list is about («اسم الشهيد»), 2 = a name header as it is usually written, 1 = it says «اسم»,
     * 0 = nothing, -1 = it is about somebody else.
     */
    public function nameScore(mixed $cell, ?SheetProfileColumns $profile = null): int
    {
        $profile ??= SheetProfileColumns::payments();
        $key = $this->key($cell);

        return match (true) {
            $this->aboutOtherPerson($cell, $profile) => -1,
            $this->namesListed('name', $cell, $profile) => 3,
            $this->isOneOf($key, self::EXACT_NAMES) => 2,
            $this->holds($key, self::NAME_WORDS) => 1,
            default => 0,
        };
    }

    /**
     * The same order for the ID, 0 = no ID header. The check of a payment sheet does not weigh its headers: there any
     * of them is 1.
     */
    public function idScore(mixed $cell, ?SheetProfileColumns $profile = null): int
    {
        $profile ??= SheetProfileColumns::payments();
        $key = $this->key($cell);

        return match (true) {
            ! $this->matches('id', $cell, $profile) => 0,
            $this->namesListed('id', $cell, $profile) => 3,
            $profile->isList() && $this->isOneOf($key, self::EXACT_IDS) => 2,
            default => 1,
        };
    }

    /** A relative is somebody else only once it is known whom the list is about. */
    public function aboutOtherPerson(mixed $cell, ?SheetProfileColumns $profile = null): bool
    {
        $listed = $profile?->listed();
        $others = $listed === null
            ? self::OTHER_PERSON
            : array_diff(array_map($this->form(...), [...self::OTHER_PERSON, ...self::RELATIVES]), array_map($this->form(...), $listed));

        return $this->holds($this->key($cell), $others);
    }

    /** Whether the header names whom the list is about, and nobody else: one unknown word may be another person, as in «اسم قائد الشهيد». */
    public function namesListed(string $role, mixed $cell, SheetProfileColumns $profile): bool
    {
        $key = $this->key($cell);
        $listed = $profile->listed() ?? [];

        return $this->holds($key, $listed)
            && $this->saysOnly($key, [...$profile->words($role), ...($profile->beside($role) ?? []), ...$listed]);
    }

    /** Whether the column under this header, when it holds names, starts what the sheet tells of one more person. */
    public function namesSomebody(mixed $cell, SheetProfileColumns $profile): bool
    {
        return $this->nameScore($cell, $profile) !== 0 && ! $this->holds($this->key($cell), self::MOTHER);
    }

    /** The columns of a list, told by the header of its names whom it is about. */
    public function about(mixed $nameHeader, SheetProfileColumns $profile): SheetProfileColumns
    {
        $known = array_map($this->form(...), [...($profile->beside('name') ?? []), ...$profile->words('id')]);

        return $profile->about(array_values(array_diff(explode(' ', $this->key($nameHeader)), $known, [''])));
    }

    public function saysDate(mixed $cell): bool
    {
        return $this->holds($this->key($cell), self::DATE_WORDS);
    }

    /**
     * Whether a header of a saved list tells this of the listed person and not of somebody or something else. A phone or
     * a date is kept as theirs, so one unknown word is enough to leave it to the user: «جوال الجار», «ظروف الاستشهاد».
     */
    public function tellsOfListed(string $role, mixed $cell, SheetProfileColumns $profile): bool
    {
        if ($this->aboutOtherPerson($cell, $profile)) {
            return false;
        }
        $beside = $profile->beside($role);

        return $beside === null
            || ($role === 'date' && $this->saysDate($cell))
            || $this->saysOnly($this->key($cell), [...$profile->words($role), ...$beside, ...($profile->listed() ?? [])]);
    }

    /** The Excel row number of the header, or null when the sheet has none. */
    public function headerRow(RawSheet $sheet, ?SheetProfileColumns $profile = null): ?int
    {
        $profile ??= SheetProfileColumns::payments();
        $top = array_slice($sheet->rows, 0, self::SCAN_ROWS, true);

        return $this->firstRow($top, fn (array $cells): bool => $this->hasListedHeader($cells))
            ?? $this->firstRow($top, fn (array $cells): bool => $this->countHeaderWords($cells, $profile) >= 2);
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
    private function countHeaderWords(array $cells, SheetProfileColumns $profile): int
    {
        return count(array_filter($cells, fn (mixed $cell): bool => $this->isHeaderWord($cell, $profile)));
    }

    /** A cell with digits is data or a title with a date, never a header. */
    private function isHeaderWord(mixed $cell, SheetProfileColumns $profile): bool
    {
        $key = $this->key($cell);
        if (preg_match('/\d/', $key) === 1) {
            return false;
        }
        // A martyrs list takes only its own date column, but any date heading still shows where the header is.
        if ($this->holds($key, self::NAME_WORDS) || $this->isOneOf($key, $profile->listed() ?? [])
            || ($profile->isList() && $this->holds($key, self::DATE_WORDS))) {
            return true;
        }
        foreach (['serial', ...array_diff($profile->roles(), ['name'])] as $role) {
            if ($this->matches($role, $cell, $profile)) {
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

    /** @param  array<int, string>  $phrases */
    private function holds(string $key, array $phrases): bool
    {
        foreach ($phrases as $phrase) {
            if (str_contains(" {$key} ", " {$this->form($phrase)} ")) {
                return true;
            }
        }

        return false;
    }

    /** @param  list<string>  $words */
    private function saysOnly(string $key, array $words): bool
    {
        return array_diff(explode(' ', $key), array_map($this->form(...), $words)) === [];
    }

    private function form(string $phrase): string
    {
        return $this->forms[$phrase] ??= ArabicNormalizer::forSearch($phrase);
    }
}
