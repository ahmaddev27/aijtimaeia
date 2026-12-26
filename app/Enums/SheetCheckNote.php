<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What the reader of a result row should know. The order of the cases is the order they are shown in. */
enum SheetCheckNote: string implements HasArabicLabel
{
    case HiddenRecord = 'hidden_record';
    case ChoiceStale = 'choice_stale';
    case IdNameConflict = 'id_name_conflict';
    case SamePersonTwice = 'same_person_twice';
    case SameNameSeveral = 'same_name_several';
    case RecipientSimilar = 'recipient_similar';
    case NearNames = 'near_names';
    case IncompleteName = 'incomplete_name';
    case NoIdentity = 'no_identity';
    case HiddenMore = 'hidden_more';
    case Duplicate = 'duplicate';
    case NameDiffers = 'name_differs';
    case IdUnknown = 'id_unknown';
    case IdInvalid = 'id_invalid';
    case SameNameNone = 'same_name_none';
    case Deleted = 'deleted';
    case OtherSpelling = 'other_spelling';
    case ChosenByUser = 'chosen_by_user';
    case ChosenNone = 'chosen_none';
    case GovernorateUsed = 'governorate_used';
    case IdPadded = 'id_padded';
    case AmountDiffers = 'amount_differs';
    case DateDiffers = 'date_differs';

    public function label(): string
    {
        return match ($this) {
            self::HiddenRecord => 'قد يكون له سجل لا تملك صلاحية عرضه، راجع المسؤول',
            self::ChoiceStale => 'تغيّرت البيانات بعد اختيارك، اختر من جديد',
            self::IdNameConflict => 'رقم الهوية مسجل باسم آخر',
            self::SamePersonTwice => 'الشخص نفسه ظهر في سطر آخر ببيانات مختلفة',
            self::SameNameSeveral => 'أكثر من شخص بهذا الاسم',
            self::RecipientSimilar => 'استلم شخص اسمه مشابه',
            self::NearNames => 'الاسم غير مطابق، وهناك أسماء قريبة',
            self::IncompleteName => 'الاسم ناقص',
            self::NoIdentity => 'لا يوجد اسم ولا رقم هوية صحيح',
            self::HiddenMore => 'له سجل آخر لا تملك صلاحية عرضه',
            self::Duplicate => 'مكرر في الملف',
            self::NameDiffers => 'الاسم في الملف يختلف عن اسم صاحب الهوية',
            self::IdUnknown => 'رقم الهوية في الملف غير موجود في السجل',
            self::IdInvalid => 'رقم الهوية في الملف غير صحيح',
            self::SameNameNone => 'أكثر من شخص بهذا الاسم، ولم يستلم أي منهم',
            self::Deleted => 'محذوف من السجل',
            self::OtherSpelling => 'الاسم في السجل مكتوب بشكل آخر',
            self::ChosenByUser => 'حسب اختيارك',
            self::ChosenNone => 'اخترت: لا أحد منهم',
            self::GovernorateUsed => 'حُدد حسب المحافظة',
            self::IdPadded => 'أضيف الصفر الناقص إلى رقم الهوية',
            self::AmountDiffers => 'المبلغ في الملف مختلف',
            self::DateDiffers => 'التاريخ في الملف مختلف',
        };
    }
}
