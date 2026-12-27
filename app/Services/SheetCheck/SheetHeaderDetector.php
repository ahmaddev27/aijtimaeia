<?php

namespace App\Services\SheetCheck;

/** Tells from its heading what a column holds and, in a saved list, whether that is about the listed people. */
final class SheetHeaderDetector
{
    private const EXACT_NAMES = [
        'الاسم', 'اسم', 'الاسم رباعي', 'الاسم الرباعي', 'اسم المستفيد', 'المستفيد', 'الاسم الكامل', 'الاسم كاملا',
        'اسم المستفيد رباعي', 'الاسم الثلاثي', 'الاسم الخماسي', 'اسم المواطن', 'اسم الاخ',
    ];

    private const NAME_WORDS = ['اسم', 'الاسم'];

    /** A list that names them is about them, also when it writes their guardians first. */
    private const WARDS = ['اليتيم', 'اليتيمة', 'الطالب', 'الطالبة'];

    /** Who may head the names of a list without the word «اسم». */
    private const LONE_PEOPLE = [
        'الطالب', 'الطالبة', 'الطلاب', 'اليتيم', 'اليتيمة', 'الأيتام', 'الأرملة', 'الأرامل', 'المريض', 'المريضة', 'المرضى',
        'الجريح', 'الجريحة', 'الجرحى', 'الأسير', 'الأسيرة', 'الأسرى', 'الطفل', 'الطفلة', 'الأطفال', 'الشهيد', 'الشهيدة', 'الشهداء',
        'المستفيد', 'المستفيدة', 'المستفيد/ة', 'المستفيدين', 'المستفيدون', 'المستفيدات', 'رب الأسرة', 'ربة الأسرة', 'رب العائلة',
    ];

    /** What makes «اسم الشهيد الحركي» another name than the one he is registered with. */
    private const OTHER_NAMES = [
        'الحركي', 'المستعار', 'بالإنجليزية', 'بالإنجليزي', 'باللغة الإنجليزية', 'الإنجليزية', 'الإنجليزي',
    ];

    /** The name of the sheet, and what people are called beside their name. */
    private const NOT_A_PERSONS_NAME = [
        'اسم الكشف', 'اسم الملف', 'اسم القائمة', 'اسم النموذج', 'الشهرة', 'الكنية', 'اللقب', ...self::OTHER_NAMES,
    ];

    /** What has a name or a place without being anybody. */
    private const THINGS = [
        'المشروع', 'المؤسسة', 'الجمعية', 'الجهة', 'الشركة', 'المحل', 'المتجر', 'المركز', 'المدرسة', 'الروضة', 'الجامعة', 'الكلية',
        'المعهد', 'المستشفى', 'المسجد', 'البنك', 'الفرع', 'المنطقة', 'الحي', 'المخيم', 'المدينة', 'البلدة', 'القرية', 'المحافظة',
        'الشارع', 'الشعبة', 'الكتيبة', 'السرية', 'الفصيل', 'القاطع', 'الوحدة', 'اللجنة', 'القسم', 'الإقليم', 'الصف', 'النادي', 'الدولة',
        'الوظيفة', 'المهنة', 'العنوان', 'السكن', 'المكان', 'النزوح', 'الإقامة', 'المنشأة', 'المبادرة', 'التجمع', 'الموقع', 'النقطة',
        'الدورة', 'البرنامج', 'الفريق', 'المطعم', 'البقالة', 'المصنع', 'الورشة', 'المزرعة', 'العيادة', 'الصيدلية', 'المكتب',
    ];

    private const EXACT_IDS = ['الهوية', 'رقم الهوية', 'هوية', 'الرقم الوطني', 'رقم الوطنية', 'ID'];

    /** What «هوية» may say next without telling whose it is. */
    private const ID_KINDS = ['الشخصية', 'شخصية', 'الوطنية', 'وطنية', 'المدنية', 'مدنية', 'إن', 'حسب', 'أو', 'من', 'المتوفى'];

    private const SERIALS = ['الرقم', 'م', 'رقم', 'مسلسل', 'التسلسل'];

    private const SERIAL_SIGN = '#';

    /** The joined forms are for «مكان وتاريخ الاستشهاد». */
    private const DATE_WORDS = ['التاريخ', 'تاريخ', 'والتاريخ', 'وتاريخ'];

    private const NOT_A_PAYMENT_DATE = ['الميلاد', 'ميلاد'];

    private const NOT_A_LIST_DATE = [...self::NOT_A_PAYMENT_DATE, 'الولادة', 'ولادة'];

    public function __construct(
        private readonly SheetHeadingParser $headings,
        private readonly SheetOtherPersonDetector $others,
    ) {}

    /** @param  string  $role  'serial' or a role of the profile other than 'name' */
    public function matches(string $role, mixed $cell, ?SheetProfileColumns $profile = null): bool
    {
        $profile ??= SheetProfileColumns::payments();
        $key = $this->headings->key($cell);
        if ($role === 'serial') {
            return $this->headings->isOneOf($key, self::SERIALS) || $this->headings->shown($cell) === self::SERIAL_SIGN;
        }
        if ($role === 'date' && $this->headings->holds($key, $profile->isList() ? self::NOT_A_LIST_DATE : self::NOT_A_PAYMENT_DATE)) {
            return false;
        }

        return $this->headings->holds($key, $profile->words($role));
    }

    /** Whether the heading belongs to something else than names, «رقم الهوية» or a serial. */
    public function headsAnotherRole(mixed $cell, SheetProfileColumns $profile): bool
    {
        return array_any(
            ['serial', ...array_diff($profile->roles(), ['name'])],
            fn (string $role): bool => $this->matches($role, $cell, $profile),
        );
    }

    /** Whether names or IDs are usually headed like this. */
    public function isUsual(mixed $cell): bool
    {
        return $this->nameScore($cell) === 2 || $this->headings->isOneOf($this->headings->key($cell), self::EXACT_IDS);
    }

    /**
     * 3 = it names whom the list is about («اسم الشهيد»), 2 = a name header as it is usually written, 1 = it says «اسم»,
     * 0 = nothing, -1 = it is about somebody else.
     */
    public function nameScore(mixed $cell, ?SheetProfileColumns $profile = null): int
    {
        $profile ??= SheetProfileColumns::payments();
        $key = $this->headings->key($cell);

        return match (true) {
            $this->others->isAbout($key, $profile) => -1,
            $this->namesListed('name', $cell, $profile) => 3,
            $this->opensWithListed($key, $profile) => $this->namesNobody($cell, $profile) ? 2 : 3,
            $this->headings->isOneOf($key, self::EXACT_NAMES) => 2,
            $profile->isList() => $this->listNameScore($cell, $key, $profile),
            default => (int) $this->headings->holds($key, self::NAME_WORDS),
        };
    }

    /**
     * The same order for the ID, 0 = no ID header. The check of a payment sheet does not weigh its headers: there any
     * of them is 1.
     */
    public function idScore(mixed $cell, ?SheetProfileColumns $profile = null): int
    {
        $profile ??= SheetProfileColumns::payments();
        $key = $this->headings->key($cell);

        return match (true) {
            $this->others->isAbout($key, $profile) => -1,
            ! $this->matches('id', $cell, $profile) => 0,
            ! $profile->isList() => 1,
            $this->namesListed('id', $cell, $profile) => 3,
            $this->saysWhoseId($key, $profile) => -1,
            $this->headings->isOneOf($key, self::EXACT_IDS) => 2,
            default => 1,
        };
    }

    /** Whether a heading of a saved list tells that its column holds no names of people, however much it reads like them. */
    public function namesNobody(mixed $cell, SheetProfileColumns $profile): bool
    {
        if (! $profile->isList()) {
            return false;
        }
        $key = $this->headings->key($cell);
        $thing = $this->headings->unknown($key, $this->ownNameWords($profile))[0] ?? '';

        return $this->headings->holds($key, self::NOT_A_PERSONS_NAME)
            || $this->headings->isOneOf($thing, $this->headings->bothForms(self::THINGS));
    }

    /** Whether the header names whom the list is about, and nobody else: one unknown word may be another person, as in «اسم قائد الشهيد». */
    public function namesListed(string $role, mixed $cell, SheetProfileColumns $profile): bool
    {
        $key = $this->headings->key($cell);

        return $this->headings->holds($key, $profile->listed() ?? [])
            && $this->headings->saysOnly($key, $this->ownWords($role, $key, $profile));
    }

    /**
     * The columns of a list, told by the header of its names whom it is about: in «اسم أرملة الشهيد» the widow, whose
     * header may also name him.
     */
    public function about(mixed $nameHeader, SheetProfileColumns $profile): SheetProfileColumns
    {
        $said = $this->headings->unknown($this->headings->key($nameHeader), $this->ownNameWords($profile));

        return $profile->about(
            $this->headings->bothForms(array_slice($said, 0, 1)),
            $this->headings->bothForms(array_slice($said, 1)),
        );
    }

    public function saysDate(mixed $cell): bool
    {
        return $this->headings->holds($this->headings->key($cell), self::DATE_WORDS);
    }

    /**
     * Whether a header of a saved list tells this of the listed person and not of somebody or something else. A phone or
     * a date is kept as theirs, so one unknown word is enough to leave it to the user: «جوال الجار», «ظروف الاستشهاد».
     */
    public function tellsOfListed(string $role, mixed $cell, SheetProfileColumns $profile): bool
    {
        $key = $this->headings->key($cell);

        return ! $this->others->isAbout($key, $profile)
            && ($profile->beside($role) === null
                || ($role === 'date' && $this->saysDate($cell))
                || $this->headings->saysOnly($key, $this->ownWords($role, $key, $profile)));
    }

    /** «اسم الشهيد كما في البطاقة» is his name, whatever such a heading adds, unless it asks for another name of his. */
    private function opensWithListed(string $key, SheetProfileColumns $profile): bool
    {
        $words = explode(' ', $key, 3);

        return isset($words[1])
            && $this->headings->saysName($words[0])
            && $this->headings->isOneOf($words[1], $profile->listed() ?? [])
            && ! $this->headings->beginsWith($words[2] ?? '', self::OTHER_NAMES);
    }

    /** The heading of names in a saved list, once it is about nobody else and not written as usual. */
    private function listNameScore(mixed $cell, string $key, SheetProfileColumns $profile): int
    {
        $own = $profile->beside('name') ?? [];
        $saysName = $this->headings->saysName($key);

        return match (true) {
            $this->namesNobody($cell, $profile) => 0,
            $saysName && $this->headings->saysOnly($key, $own) => 2,
            $profile->listed() === null && $this->headings->holds($key, self::WARDS)
                && $this->headings->saysOnly($key, [...$own, ...self::WARDS]) => 2,
            $saysName || $this->headings->isOneOf($key, self::LONE_PEOPLE) => 1,
            default => 0,
        };
    }

    /**
     * Whether an ID heading names somebody the list is not about: «رقم الهوية (المستفيد)» beside a martyr. In «هوية
     * الحاضنة» the word after «هوية» tells it, unless that only says which kind of number it is.
     */
    private function saysWhoseId(string $key, SheetProfileColumns $profile): bool
    {
        $listed = $profile->listed() ?? [];
        if ($listed !== [] && ! $this->headings->holds($key, $listed) && $this->headings->holds($key, self::LONE_PEOPLE)) {
            return true;
        }

        return preg_match('/(?:^| )هويه (\p{L}+)/u', $key, $found) === 1
            && ! $this->headings->isOneOf($found[1], [...$listed, ...($profile->beside('id') ?? []), ...self::ID_KINDS]);
    }

    /** @return array<int, string> */
    private function ownNameWords(SheetProfileColumns $profile): array
    {
        return [...($profile->beside('name') ?? []), ...$profile->words('id')];
    }

    /** @return array<int, string> what this header may say while it tells of the listed person */
    private function ownWords(string $role, string $key, SheetProfileColumns $profile): array
    {
        $listed = $profile->listed() ?? [];
        $around = $this->headings->holds($key, $listed) ? $profile->around() : [];

        return [...$profile->words($role), ...($profile->beside($role) ?? []), ...$listed, ...$around];
    }
}
