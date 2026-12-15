<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/**
 * The date column a list's period filter reads. The dashboard cards count by the moment a study was disbursed,
 * rejected or created, so their links must filter the list on that same column, never on the letter date.
 */
enum ListDateBasis: string implements HasArabicLabel
{
    case LetterDate = 'letter_date';
    case CreatedAt = 'created_at';
    case DisbursedAt = 'disbursed_at';
    case RejectedAt = 'rejected_at';

    public function label(): string
    {
        return match ($this) {
            self::LetterDate => 'تاريخ الكتاب',
            self::CreatedAt => 'تاريخ الإنشاء',
            self::DisbursedAt => 'تاريخ الصرف',
            self::RejectedAt => 'تاريخ الرفض',
        };
    }

    /** Letter dates are plain dates; the other columns are UTC instants that must be cut at business-day midnight. */
    public function isInstant(): bool
    {
        return $this !== self::LetterDate;
    }

    /**
     * The date that decides the month of a study with this status in the monthly sheet: the moment it was disbursed,
     * the moment it was rejected, otherwise the letter date. The page's sentence reads this same rule.
     */
    public static function forStatus(?CaseStudyStatus $status): self
    {
        return match ($status) {
            CaseStudyStatus::Disbursed => self::DisbursedAt,
            CaseStudyStatus::Rejected => self::RejectedAt,
            default => self::LetterDate,
        };
    }

    /**
     * The bases an external-case list offers: it has no creation filter on the dashboard.
     *
     * @return list<self>
     */
    public static function forExternalCases(): array
    {
        return [self::LetterDate, self::DisbursedAt, self::RejectedAt];
    }

    /**
     * The choices of the «الفترة حسب» filter. The letter date is what an empty choice means, so it is not listed.
     *
     * @param  list<self>  $bases
     * @return list<array{value: string, label: string}>
     */
    public static function options(array $bases): array
    {
        return array_values(array_map(
            fn (self $basis): array => ['value' => $basis->value, 'label' => $basis->label()],
            array_filter($bases, fn (self $basis): bool => $basis !== self::LetterDate),
        ));
    }
}
