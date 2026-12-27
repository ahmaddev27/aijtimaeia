<?php

namespace App\Services\SheetCheck;

use App\Services\Import\HeaderSynonyms;

/** Which columns an upload is about, and the words their headers are written with. */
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

    /** What the heading of a second phone adds to the words of a phone. */
    private const SECOND_PHONE_WORDS = ['تيار', 'بديل', 'إضافي', 'آخر', 'ثاني', 'الثاني'];

    private const TASK_WORDS = ['المهمة', 'مهمة'];

    /** Beside the usual words, so a list of martyrs keeps its date. */
    private const MARTYRDOM_WORDS = ['الاستشهاد', 'استشهاد', 'استشهاده', 'استشهادها', 'الارتقاء', 'ارتقاء'];

    /** «يوم الاستشهاد» and «ت. الاستشهاد» tell when, «ظروف الاستشهاد» does not. */
    private const DATE_PARTS = ['يوم', 'شهر', 'سنة', 'عام', 'ت'];

    /** What a saved list may call the people in it. */
    private const PEOPLE = ['المستفيد', 'العضو', 'المواطن', 'الجريح', 'الأسير', 'الطالب', 'المريض'];

    /**
     * @param  array<string, list<string>>  $words  role => words or phrases a header may hold; the name is told by its own rules
     * @param  list<string>  $optional  the roles taken by their header alone, in the order they claim a column
     * @param  array<string, list<string>>  $beside  role => what else its header may say while it is surely about the listed person
     * @param  list<string>|null  $listed  the words that name whom the list is about, null as long as nothing has told it
     * @param  list<string>  $around  what a header may add to those words while it is still about them
     */
    private function __construct(
        private array $words,
        private array $optional,
        private bool $list,
        private array $beside = [],
        private ?array $listed = null,
        private array $around = [],
    ) {}

    /** The columns of the sheet check. */
    public static function payments(): self
    {
        return new self(self::PAYMENT_WORDS, ['governorate', 'amount', 'currency', 'date'], false);
    }

    /** The columns of a saved list. */
    public static function savedList(): self
    {
        $words = [
            'id' => self::PAYMENT_WORDS['id'],
            'phone' => self::PHONE_WORDS,
            'phone_secondary' => [
                ...HeaderSynonyms::labels('phone_secondary'), 'جوال تيار', 'جوال بديل', 'جوال إضافي', 'جوال آخر', 'جوال ثاني',
                'الجوال الثاني',
            ],
            'governorate' => self::PAYMENT_WORDS['governorate'],
            'sector' => HeaderSynonyms::labels('sector'),
            'region' => HeaderSynonyms::labels('region'),
            'task' => self::TASK_WORDS,
            'gender' => HeaderSynonyms::labels('gender'),
            'date' => [...self::PAYMENT_WORDS['date'], ...self::MARTYRDOM_WORDS],
        ];
        $beside = [
            'name' => self::OWN_NAME_WORDS,
            'id' => self::OWN_ID_WORDS,
            'phone' => self::OWN_PHONE_WORDS,
            // The words of the role are phrases, so each word the heading may hold is listed here.
            'phone_secondary' => [...self::PHONE_WORDS, ...self::OWN_PHONE_WORDS, ...self::SECOND_PHONE_WORDS],
            'date' => self::DATE_PARTS,
        ];
        // The date claims first: «تاريخ المهمة» is a date, not a task. A second phone before the first: it says «جوال» too.
        $optional = ['governorate', 'date', 'phone_secondary', 'phone', 'sector', 'region', 'task', 'gender'];

        return new self($words, $optional, true, $beside);
    }

    /**
     * The same columns after the name header was read: «اسم الأرملة» makes it a list of widows.
     *
     * @param  list<string>  $listed
     * @param  list<string>  $around  what else that header says: «الشهيد» in «اسم أرملة الشهيد»
     */
    public function about(array $listed, array $around): self
    {
        return new self($this->words, $this->optional, $this->list, $this->beside, $listed, $around);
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
        $mayNameThem = ($this->listed ?? []) === [] && in_array($role, ['id', 'phone', 'phone_secondary'], true);

        return $beside !== null && $mayNameThem ? [...$beside, ...self::PEOPLE] : $beside;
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

    public function isList(): bool
    {
        return $this->list;
    }
}
