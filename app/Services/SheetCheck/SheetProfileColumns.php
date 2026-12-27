<?php

namespace App\Services\SheetCheck;

use App\Enums\SavedListKind;

/** Which columns a kind of upload is about, and the words their headers are written with. */
final readonly class SheetProfileColumns
{
    private const PAYMENT_WORDS = [
        'id' => ['الهوية', 'هوية', 'الرقم الوطني', 'رقم الوطنية', 'ID'],
        'governorate' => ['المحافظة', 'محافظة'],
        'amount' => ['المبلغ', 'مبلغ', 'القيمة', 'قيمة'],
        'currency' => ['العملة', 'عملة'],
        'date' => ['التاريخ', 'تاريخ'],
    ];

    private const PHONE_WORDS = [
        'الجوال', 'جوال', 'الهاتف', 'هاتف', 'الموبايل', 'موبايل', 'التلفون', 'تلفون', 'المحمول', 'محمول', 'التواصل',
    ];

    /** The «ة» is that of «الشهيد/ة». */
    private const OWN_NAME_WORDS = [
        'اسم', 'الاسم', 'أسماء', 'الأسماء', 'رباعي', 'الرباعي', 'رباعيا', 'كامل', 'الكامل', 'كاملا', 'بالكامل', 'ثلاثي', 'الثلاثي',
        'خماسي', 'الخماسي', 'حسب', 'الهوية', 'ة',
    ];

    private const OWN_ID_WORDS = ['رقم', 'ة'];

    /** What may stand beside a phone word while the phone is still the listed person's own. */
    private const OWN_PHONE_WORDS = [
        'رقم', 'الرقم', '1', '2', 'الأول', 'أول', 'الأساسي', 'أساسي', 'الرئيسي', 'رئيسي', 'الشخصي', 'شخصي', 'الحالي', 'الجديد',
        'الفعال', 'فعال', 'المتوفر', 'للتواصل', 'واتس', 'واتساب', 'الواتساب', 'الخلوي', 'النقال', 'الأخ', 'أخ', 'ة',
    ];

    private const TASK_WORDS = ['المهمة', 'مهمة'];

    /** A martyrs list also writes other dates, so a bare «تاريخ» says nothing there. */
    private const MARTYRDOM_WORDS = ['الاستشهاد', 'استشهاد', 'استشهاده', 'استشهادها', 'الارتقاء', 'ارتقاء'];

    /** «يوم الاستشهاد» and «ت. الاستشهاد» tell when, «ظروف الاستشهاد» does not. */
    private const DATE_PARTS = ['يوم', 'شهر', 'سنة', 'عام', 'ت'];

    private const MARTYRS = ['الشهيد', 'شهيد', 'الشهيدة', 'شهيدة', 'الشهداء', 'شهداء'];

    /** «اسم الأب الشهيد» is the martyr, «اسم أب الشهيد» and «اسم قائد الشهيد» are not. */
    private const AROUND_A_MARTYR = [
        'الأخ', 'الأخت', 'الشقيق', 'الشقيقة', 'الأب', 'الوالد', 'الأم', 'الوالدة', 'الابن', 'الابنة', 'البنت', 'الزوج', 'الزوجة',
        'الطفل', 'الطفلة', 'الرضيع', 'الشاب', 'القائد', 'البطل', 'المجاهد', 'المفقود', 'المرحوم',
    ];

    /** Beside a martyr, what follows a column of kinship is about the relative. */
    private const KINSHIP = ['القرابة', 'قرابة', 'صلة القرابة', 'صلة قرابة', 'درجة القرابة'];

    /** What a general list may call the people in it. */
    private const PEOPLE = ['المستفيد', 'العضو', 'المواطن', 'الجريح', 'الأسير', 'الطالب', 'المريض'];

    /**
     * @param  array<string, list<string>>  $words  role => words or phrases a header may hold; the name is told by its own rules
     * @param  list<string>  $optional  the roles taken by their header alone, in the order they claim a column
     * @param  array<string, list<string>>  $beside  role => what else its header may say while it is surely about the listed person
     * @param  list<string>  $byPlace  the optional roles whose plain header is about the name it stands behind
     * @param  list<string>|null  $listed  the words that name whom the list is about, null as long as nothing has told it
     * @param  list<string>  $around  what a header may add to those words while it is still about them
     * @param  list<string>  $others  what tells of somebody else in this kind of list only
     */
    private function __construct(
        private array $words,
        private array $optional,
        private bool $list,
        private array $beside = [],
        private array $byPlace = [],
        private ?array $listed = null,
        private array $around = [],
        private array $others = [],
    ) {}

    /** The columns of the sheet check. */
    public static function payments(): self
    {
        return new self(self::PAYMENT_WORDS, ['governorate', 'amount', 'currency', 'date'], false);
    }

    /** The columns of a saved list. */
    public static function savedList(SavedListKind $kind): self
    {
        $martyrs = $kind === SavedListKind::Martyrs;
        $words = [
            'id' => self::PAYMENT_WORDS['id'],
            'governorate' => self::PAYMENT_WORDS['governorate'],
            'phone' => self::PHONE_WORDS,
            'task' => self::TASK_WORDS,
            'date' => $martyrs ? self::MARTYRDOM_WORDS : self::PAYMENT_WORDS['date'],
        ];
        $beside = [
            'name' => self::OWN_NAME_WORDS,
            'id' => self::OWN_ID_WORDS,
            'phone' => self::OWN_PHONE_WORDS,
            'date' => self::DATE_PARTS,
        ];
        // The date claims first: «تاريخ المهمة» is a date, not a task.
        $optional = ['governorate', 'date', 'phone', 'task'];

        // The phone behind the name of a wife is still the family's, but not that of a martyr.
        return $martyrs
            ? new self($words, $optional, true, $beside, ['phone'], self::MARTYRS, self::AROUND_A_MARTYR, self::KINSHIP)
            : new self($words, $optional, true, $beside);
    }

    /**
     * The same columns after the name header was read: «اسم الأرملة» makes it a list of widows. A kind that tells by
     * itself whom it is about stays with that.
     *
     * @param  list<string>  $listed
     * @param  list<string>  $around  what else that header says: «الشهيد» in «اسم أرملة الشهيد»
     */
    public function about(array $listed, array $around): self
    {
        return $this->listed !== null
            ? $this
            : new self($this->words, $this->optional, $this->list, $this->beside, $this->byPlace, $listed, $around, $this->others);
    }

    /** @return list<string> the name first, then the roles that have header words */
    public function roles(): array
    {
        return ['name', ...array_keys($this->words)];
    }

    /** @return list<string> */
    public function optionalRoles(): array
    {
        return $this->optional;
    }

    /** @return list<string> */
    public function words(string $role): array
    {
        return $this->words[$role] ?? [];
    }

    /** @return list<string>|null null when nothing is laid down for the role */
    public function beside(string $role): ?array
    {
        $beside = $this->beside[$role] ?? null;
        // «هوية المستفيد» beside a plain «الاسم» is his, but not where «اسم الطالب» heads the names.
        $mayNameThem = ($this->listed ?? []) === [] && in_array($role, ['id', 'phone'], true);

        return $beside !== null && $mayNameThem ? [...$beside, ...self::PEOPLE] : $beside;
    }

    public function goesByPlace(string $role): bool
    {
        return in_array($role, $this->byPlace, true);
    }

    /** @return list<string>|null */
    public function listed(): ?array
    {
        return $this->listed;
    }

    /** @return list<string> */
    public function around(): array
    {
        return $this->around;
    }

    /** @return list<string> */
    public function others(): array
    {
        return $this->others;
    }

    public function isList(): bool
    {
        return $this->list;
    }
}
