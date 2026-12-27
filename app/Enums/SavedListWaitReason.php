<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** Why a row of a saved list is not tied to anybody yet. */
enum SavedListWaitReason: string implements HasArabicLabel
{
    case NotInStructure = 'not_in_structure';
    case NoName = 'no_name';
    case NameCut = 'name_cut';
    case ShortName = 'short_name';
    case NameOnly = 'name_only';
    case BadId = 'bad_id';
    case IdOtherName = 'id_other_name';
    case IdShared = 'id_shared';
    case IdDeleted = 'id_deleted';
    case Namesake = 'namesake';
    case PossibleSame = 'possible_same';
    case NeedsCheck = 'needs_check';
    case DeletedSameName = 'deleted_same_name';
    case RepeatedInFile = 'repeated_in_file';
    case AddFailed = 'add_failed';
    case Unlinked = 'unlinked';

    public function label(): string
    {
        return match ($this) {
            self::NotInStructure => 'غير موجود في الهيكل',
            self::NoName => 'السطر بلا اسم',
            self::NameCut => 'الاسم طويل جداً وقُص',
            self::ShortName => 'الاسم أقل من ثلاثة أسماء',
            self::NameOnly => 'اسم بلا بيانات، قد يكون توقيعاً أو ملاحظة',
            self::BadId => 'رقم الهوية غير صحيح',
            self::IdOtherName => 'رقم الهوية مسجل باسم مختلف',
            self::IdShared => 'أكثر من سجل بهذا الرقم',
            self::IdDeleted => 'صاحب رقم الهوية محذوف من الهيكل',
            self::Namesake => 'يوجد أكثر من سجل بهذا الاسم',
            self::PossibleSame => 'قد يكون مسجلاً في الهيكل',
            self::NeedsCheck => 'يحتاج تأكيداً قبل الإضافة',
            self::DeletedSameName => 'يوجد سجل محذوف بالاسم نفسه',
            self::RepeatedInFile => 'مكرر في الملف',
            self::AddFailed => 'تعذرت الإضافة إلى الهيكل',
            self::Unlinked => 'فُك الربط',
        };
    }
}
