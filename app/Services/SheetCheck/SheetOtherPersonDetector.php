<?php

namespace App\Services\SheetCheck;

/** Tells from the words of a heading that its column is about somebody else than the people of the sheet. */
final class SheetOtherPersonDetector
{
    /** A column headed like this never wins the name or the ID by itself. */
    private const OTHER_PERSON = [
        'الزوجة', 'زوجة', 'الزوج', 'زوج', 'المندوب', 'مندوب', 'المستلم', 'المستلم عن', 'الوكيل', 'وكيل', 'الام', 'ام',
        'تم بواسطة', 'بواسطة',
    ];

    private const SPOUSES = ['الزوجة', 'زوجة', 'الزوج', 'زوج'];

    /** Whom a list often names beside its people. They may be its people as well: «اسم الأرملة» in a list of widows. */
    private const RELATIVES = [
        'ولي', 'الولي', 'وليه', 'الوصي', 'وصي', 'الوصية', 'ذوي', 'ذويه', 'الأهل', 'أهل', 'أهله', 'الأقارب', 'أقارب', 'القريب', 'قريب', 'قريبه',
        'الوالد', 'والد', 'الوالدة', 'والدة', 'والدته', 'الأب', 'أب', 'أبو الشهيد', 'الابن', 'ابن', 'الابنة', 'ابنة', 'ابنته', 'البنت', 'بنت',
        'الأبناء', 'أبناء', 'الأولاد', 'أولاد', 'طفل', 'أطفال', 'أفراد', 'الأرملة', 'أرملة', 'أرملته', 'زوجته', 'زوجها',
        'الشقيق', 'شقيق', 'الشقيقة', 'شقيقة', 'شقيقته', 'أخ الشهيد', 'أخو الشهيد', 'أخت الشهيد',
        'الوريث', 'وريث', 'الورثة', 'ورثة', 'الكفيل', 'كفيل', 'الكافل', 'كافل', 'المعيل', 'معيل', 'رب', 'ربة',
        'الحاضنة', 'الحاضن', 'المرافق', 'المفوض', 'المستلمة', 'الوكيلة', 'مقدم', 'المتقدم', 'صاحب',
    ];

    /** «والدة» is left out: without its dots «والده», his father, reads the same. */
    private const MOTHER = ['الأم', 'أم', 'الوالدة', 'والدته'];

    private const MOTHERS_ID = ['هويتها', 'هوية الأم', 'هوية الوالدة', 'هوية والدته'];

    /** Whoever hands the aid over or writes the sheet: a phone behind their name is not the family's. */
    private const STRANGERS = [
        'المندوب', 'مندوب', 'المندوبة', 'المستلم', 'المستلمة', 'الوكيل', 'وكيل', 'الوكيلة', 'بواسطة', 'الموظف', 'موظف',
        'الباحث', 'الباحثة', 'باحث', 'المدخل', 'مدخل', 'المنسق', 'منسق', 'المشرف', 'مشرف', 'المسجل',
    ];

    public function __construct(private readonly SheetHeadingParser $headings) {}

    /** A relative is somebody else only once it is known whom the list is about. */
    public function isAbout(string $key, SheetProfileColumns $profile): bool
    {
        return $this->headings->holds($key, $this->others($key, $profile));
    }

    /** Whether the column writes who that is: «عنوان الزوجة» only tells something of her. */
    public function names(string $key, SheetProfileColumns $profile): bool
    {
        $others = $this->others($key, $profile);

        return $this->headings->beginsWith($key, [...$others, ...$this->strangers($profile)])
            || ($this->headings->saysName($key) && $this->headings->holds($key, $others));
    }

    public function saysSpouse(string $key): bool
    {
        return $this->headings->holds($key, self::SPOUSES);
    }

    public function saysMother(string $key): bool
    {
        return $this->headings->holds($key, self::MOTHER);
    }

    public function saysMothersId(string $key): bool
    {
        return $this->headings->holds($key, self::MOTHERS_ID);
    }

    public function saysStranger(string $key, SheetProfileColumns $profile): bool
    {
        return $this->headings->holds($key, $this->strangers($profile));
    }

    /** @return array<int, string> */
    private function others(string $key, SheetProfileColumns $profile): array
    {
        $listed = $profile->listed();
        if ($listed === null) {
            return self::OTHER_PERSON;
        }
        // «اسم الطفل الشهيد» is the martyr, «اسم الطفل» beside him is not.
        $own = $this->headings->holds($key, $listed) ? [...$listed, ...$profile->around()] : $listed;

        return array_diff(
            $this->headings->forms([...self::OTHER_PERSON, ...self::RELATIVES, ...$profile->others()]),
            $this->headings->forms($own),
        );
    }

    /** @return array<int, string> */
    private function strangers(SheetProfileColumns $profile): array
    {
        return array_diff($this->headings->forms(self::STRANGERS), $this->headings->forms($profile->listed() ?? []));
    }
}
