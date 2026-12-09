<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum DataReviewType: string implements HasArabicLabel
{
    case NameConflict = 'name_conflict';
    case DuplicateIdDifferentName = 'duplicate_id_different_name';
    case GovernorateConflict = 'governorate_conflict';
    case SectorConflict = 'sector_conflict';
    case RegionConflict = 'region_conflict';
    case PhoneConflict = 'phone_conflict';
    case GenderConflict = 'gender_conflict';
    case InvalidId = 'invalid_id';
    case MissingId = 'missing_id';
    case LookupUnresolved = 'lookup_unresolved';
    case ManualEditKept = 'manual_edit_kept';

    public function label(): string
    {
        return match ($this) {
            self::NameConflict => 'اختلاف اسم',
            self::DuplicateIdDifferentName => 'هوية مكررة باسم مختلف',
            self::GovernorateConflict => 'اختلاف محافظة',
            self::SectorConflict => 'اختلاف قاطع',
            self::RegionConflict => 'اختلاف منطقة',
            self::PhoneConflict => 'اختلاف جوال',
            self::GenderConflict => 'اختلاف جنس',
            self::InvalidId => 'هوية غير صالحة',
            self::MissingId => 'هوية مفقودة',
            self::LookupUnresolved => 'قيمة غير معروفة',
            self::ManualEditKept => 'تعديل يدوي محفوظ',
        };
    }
}
