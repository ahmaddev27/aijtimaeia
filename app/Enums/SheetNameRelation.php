<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** How a person offered for a row is related to it. The order of the cases is the rank: the closest first. */
enum SheetNameRelation: string implements HasArabicLabel
{
    case IdHolder = 'id_holder';
    case Exact = 'exact';
    case SameWords = 'same_words';
    case Spelling = 'spelling';
    case Contained = 'contained';
    case OldName = 'old_name';
    case OldId = 'old_id';
    case FirstLast = 'first_last';
    case Similar = 'similar';

    public function label(): string
    {
        return match ($this) {
            self::IdHolder => 'صاحب رقم الهوية',
            self::Exact => 'الاسم نفسه',
            self::SameWords => 'الكلمات نفسها بترتيب أو كتابة مختلفة',
            self::Spelling => 'فرق حرف',
            self::Contained => 'اسم أقصر أو أطول',
            self::OldName => 'اسمه وقت الصرف',
            self::OldId => 'رقم هويته وقت الصرف',
            self::FirstLast => 'الاسم الأول والأخير نفسهما',
            self::Similar => 'اسم مشابه',
        };
    }

    /** Known only from what a paid case kept, or looked for among the paid only: the label alone tells of a payment. */
    public function tellsOfPayment(): bool
    {
        return in_array($this, [self::OldName, self::OldId, self::Similar], true);
    }

    /** The position in the list above: a smaller number is closer. */
    public function rank(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
