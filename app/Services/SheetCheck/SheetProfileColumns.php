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

    private const PHONE_WORDS = ['الجوال', 'جوال', 'الهاتف', 'هاتف', 'الموبايل', 'موبايل'];

    private const TASK_WORDS = ['المهمة', 'مهمة'];

    /** A martyrs list also writes other dates, so a bare «تاريخ» says nothing there. */
    private const MARTYRDOM_WORDS = ['الاستشهاد', 'استشهاد', 'الارتقاء', 'ارتقاء'];

    /**
     * @param  array<string, list<string>>  $words  role => words or phrases a header may hold; the name is told by its own rules
     * @param  list<string>  $optional  the roles taken by their header alone, in the order they claim a column
     */
    private function __construct(private array $words, private array $optional, private bool $list) {}

    /** The columns of the sheet check. */
    public static function payments(): self
    {
        return new self(self::PAYMENT_WORDS, ['governorate', 'amount', 'currency', 'date'], false);
    }

    /** The columns of a saved list. */
    public static function savedList(SavedListKind $kind): self
    {
        $words = [
            'id' => self::PAYMENT_WORDS['id'],
            'governorate' => self::PAYMENT_WORDS['governorate'],
            'phone' => self::PHONE_WORDS,
            'task' => self::TASK_WORDS,
            'date' => $kind === SavedListKind::Martyrs ? self::MARTYRDOM_WORDS : self::PAYMENT_WORDS['date'],
        ];

        // The date claims first: «تاريخ المهمة» is a date, not a task.
        return new self($words, ['governorate', 'date', 'phone', 'task'], true);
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

    public function isList(): bool
    {
        return $this->list;
    }
}
