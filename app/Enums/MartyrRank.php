<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The organisational rank of a martyr; any other title is kept free in `rank_other`. */
enum MartyrRank: string implements HasArabicLabel
{
    case SectionSecretary = 'section_secretary';
    case RegionMember = 'region_member';
    case SectorMember = 'sector_member';
    case CouncilMember = 'council_member';
    case ArenaMember = 'arena_member';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::SectionSecretary => 'أمين سر شعبة',
            self::RegionMember => 'عضو منطقة',
            self::SectorMember => 'عضو قاطع',
            self::CouncilMember => 'عضو مجلس تنظيمي',
            self::ArenaMember => 'عضو ساحة',
            self::Other => 'أخرى',
        };
    }
}
